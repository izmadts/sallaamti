<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\LeadStatusChange;
use App\Models\MatchmakingTimelineEvent;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// Owner, 30 Dec 2026: a lead went back to unassigned (closed, released or
// taken back) and the client paid later. The admin lead page shows every
// counselor / CR who held or worked on it, from the timeline, so the admin
// can give it back to the right one and their commission is made.
class LeadHolders
{
    private const CONTACT_EVENTS = ['contact_call', 'contact_whatsapp', 'contact_copy', 'call_logged'];

    /**
     * People who held or worked on the lead, most recent first. Each row:
     * user, periods [[from, to|null]], created, contacts, notes, receipt,
     * last_at, holds_now.
     */
    public static function for(Lead $lead): Collection
    {
        $rows = [];
        $touch = function (?int $id, ?Carbon $at) use (&$rows) {
            if (! $id) {
                return null;
            }
            $rows[$id] ??= ['periods' => [], 'created' => false, 'contacts' => 0, 'notes' => 0, 'receipt' => false, 'last_at' => null];
            if ($at && (! $rows[$id]['last_at'] || $at->gt($rows[$id]['last_at']))) {
                $rows[$id]['last_at'] = $at;
            }

            return $id;
        };

        $events = MatchmakingTimelineEvent::where('lead_id', $lead->id)->orderBy('created_at')->orderBy('id')
            ->get(['event_type', 'matchmaker_id', 'meta', 'created_at']);

        // Who held it, and when: the assignment history.
        $open = [];
        foreach ($events->where('event_type', 'assignment_changed') as $e) {
            $from = (int) ($e->meta['from'] ?? 0) ?: null;
            $to = (int) ($e->meta['to'] ?? 0) ?: null;
            if ($from && isset($open[$from])) {
                $rows[$from]['periods'][] = [$open[$from], $e->created_at];
                unset($open[$from]);
                $touch($from, $e->created_at);
            } elseif ($from) {
                // Held from before the history: from the lead's start.
                $touch($from, $e->created_at);
                $rows[$from]['periods'][] = [null, $e->created_at];
            }
            if ($to) {
                $touch($to, $e->created_at);
                $open[$to] = $e->created_at;
            }
        }
        foreach ($open as $id => $since) {
            $rows[$id]['periods'][] = [$since, null];
        }

        // Status history rows carry the holder at the time (also the old, backfilled ones).
        foreach (LeadStatusChange::where('lead_id', $lead->id)->whereNotNull('assigned_to')->get(['assigned_to', 'changed_at']) as $c) {
            $touch((int) $c->assigned_to, $c->changed_at ? Carbon::parse($c->changed_at) : null);
        }

        // Calls / WhatsApp / notes by counselors.
        foreach ($events->whereNotNull('matchmaker_id') as $e) {
            $id = (int) $e->matchmaker_id;
            if (in_array($e->event_type, self::CONTACT_EVENTS, true)) {
                $touch($id, $e->created_at);
                $rows[$id]['contacts']++;
            } elseif ($e->event_type !== 'assignment_changed') {
                $touch($id, $e->created_at);
                $rows[$id]['notes']++;
            }
        }

        if ($lead->created_by) {
            $touch((int) $lead->created_by, $lead->created_at);
            $rows[(int) $lead->created_by]['created'] = true;
        }
        $profile = $lead->nikahProfile;
        if ($profile?->payment_submitted_by) {
            $touch((int) $profile->payment_submitted_by, $profile->payment_submitted_at ? Carbon::parse($profile->payment_submitted_at) : null);
            $rows[(int) $profile->payment_submitted_by]['receipt'] = true;
        }
        if ($lead->assigned_to) {
            $touch((int) $lead->assigned_to, null);
        }

        $users = User::whereIn('id', array_keys($rows))->get(['id', 'name', 'is_active'])->keyBy('id');

        return collect($rows)
            ->map(function ($row, $id) use ($users, $lead) {
                $user = $users[$id] ?? null;
                // Admins / office staff and members are not "counselors" here,
                // even when the admin account also has the counselor role (31 Dec 2026).
                if (! $user || ! ($user->hasRole('matchmaker') || $user->hasRole('matchmaker_trainee'))
                    || $user->hasRole('admin') || (bool) rescue(fn () => $user->checkPermissionTo('leads.manage'), false, false)) {
                    return null;
                }

                return $row + [
                    'user' => $user,
                    'is_cr' => CustomerService::isCsr($user),
                    'holds_now' => (int) $lead->assigned_to === (int) $id,
                    'held' => $row['periods'] !== [],
                ];
            })
            ->filter()
            ->sortByDesc(fn ($r) => [$r['holds_now'] ? 1 : 0, $r['held'] ? 1 : 0, $r['last_at']?->timestamp ?? 0])
            ->values();
    }

    // The one to suggest: the most recent holder who is still active.
    public static function suggested(Collection $holders): ?array
    {
        return $holders->filter(fn ($r) => $r['held'] && $r['user']->is_active && ! $r['holds_now'])
            ->sortByDesc(fn ($r) => collect($r['periods'])->map(fn ($p) => ($p[1] ?? now())->timestamp)->max())
            ->first();
    }
}
