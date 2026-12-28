<?php

namespace App\Support;

use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 29 Dec 2026: the NC dashboard counts per period need each lead's
// status history. New changes are written by the Lead model; this fills in
// the old ones once, from the lead timeline ("Status changed to Verified."),
// and sets leads.status_changed_at / assigned_at where they are still empty.
// Runs from the migration; safe to run again (nc:backfill-lead-history).
class LeadHistoryBackfill
{
    public static function run(): int
    {
        if (! Schema::hasTable('lead_status_changes') || ! Schema::hasTable('matchmaking_timeline_events')
            || DB::table('lead_status_changes')->where('backfilled', true)->exists()) {
            return 0;
        }

        $labels = [];
        foreach (Lead::STATUSES as $key => $s) {
            $labels[mb_strtolower($s['label'])] = $key;
        }
        // Sorted longest first so "Profile · Payment Pending" wins over shorter labels.
        uksort($labels, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        $written = 0;
        DB::table('leads')->select('id', 'assigned_to', 'status', 'created_at', 'assigned_at', 'status_changed_at')
            ->orderBy('id')->chunk(500, function ($leads) use ($labels, &$written) {
                $ids = $leads->pluck('id')->all();
                $events = DB::table('matchmaking_timeline_events')->whereIn('lead_id', $ids)
                    ->whereIn('event_type', ['status_changed', 'assignment_changed'])
                    ->orderBy('created_at')->orderBy('id')
                    ->get(['lead_id', 'event_type', 'description', 'matchmaker_id', 'meta', 'created_at'])
                    ->groupBy('lead_id');

                $rows = [];
                foreach ($leads as $lead) {
                    $list = $events[$lead->id] ?? collect();
                    $assignments = $list->where('event_type', 'assignment_changed')->map(function ($e) {
                        $m = json_decode((string) $e->meta, true) ?: [];

                        return ['at' => $e->created_at, 'from' => $m['from'] ?? null, 'to' => $m['to'] ?? null];
                    })->values();

                    $from = null;
                    $last = null;
                    foreach ($list->where('event_type', 'status_changed') as $e) {
                        $to = self::statusFrom((string) $e->description, $labels);
                        if (! $to || $to === $from) {
                            continue;
                        }
                        $rows[] = [
                            'lead_id' => $lead->id,
                            'from_status' => $from,
                            'to_status' => $to,
                            'assigned_to' => self::holderAt($assignments, $e->created_at, $lead->assigned_to),
                            'changed_by' => $e->matchmaker_id,
                            'changed_at' => $e->created_at,
                            'backfilled' => true,
                        ];
                        $from = $to;
                        $last = $e->created_at;
                    }

                    $update = [];
                    if (! $lead->status_changed_at && $last) {
                        $update['status_changed_at'] = $last;
                    }
                    if (! $lead->assigned_at && $lead->assigned_to) {
                        $given = $assignments->filter(fn ($a) => (int) $a['to'] === (int) $lead->assigned_to)->last();
                        $update['assigned_at'] = $given['at'] ?? $lead->created_at;
                    }
                    if ($update) {
                        DB::table('leads')->where('id', $lead->id)->update($update);
                    }
                }
                foreach (array_chunk($rows, 500) as $part) {
                    DB::table('lead_status_changes')->insert($part);
                }
                $written += count($rows);
            });

        return $written;
    }

    private static function statusFrom(string $text, array $labels): ?string
    {
        if (! preg_match('/\bto\s+"?([^".(]+?)"?\s*(?:automatically|\.|\(|$)/iu', $text, $m)) {
            return null;
        }
        $label = mb_strtolower(trim($m[1]));

        return $labels[$label] ?? null;
    }

    // Who held the lead at $at: the last hand-over before it, else the
    // first hand-over's "from", else whoever holds it now.
    private static function holderAt($assignments, $at, $current): ?int
    {
        $before = $assignments->filter(fn ($a) => $a['at'] <= $at)->last();
        if ($before) {
            return $before['to'] ? (int) $before['to'] : null;
        }
        $after = $assignments->first();
        if ($after) {
            return $after['from'] ? (int) $after['from'] : null;
        }

        return $current ? (int) $current : null;
    }
}
