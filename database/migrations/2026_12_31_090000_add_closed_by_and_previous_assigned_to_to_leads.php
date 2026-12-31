<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 31 Dec 2026:
// - closed_by: who closed the lead (the counselor whose close request the
//   admin approved, or whoever closed it directly). Only leads closed by a
//   plain Nikah Counselor go to the No WhatsApp queue; closed by the admin
//   or a CR = closed for good.
// - previous_assigned_to: who held it last, shown on the lead lists when
//   nobody has it now.
// No foreign keys (live DB, errno 150): indexed ids, cleaned in code.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            if (! Schema::hasColumn('leads', 'closed_by')) {
                $table->unsignedBigInteger('closed_by')->nullable()->index();
            }
            if (! Schema::hasColumn('leads', 'previous_assigned_to')) {
                $table->unsignedBigInteger('previous_assigned_to')->nullable()->index();
            }
        });

        $this->backfill();
    }

    private function backfill(): void
    {
        $closing = ['closed', 'not_interested', 'number_not_valid'];

        DB::table('leads')->select('id', 'status', 'assigned_to')->orderBy('id')->chunk(500, function ($leads) use ($closing) {
            $ids = $leads->pluck('id')->all();

            // Last holder: the newest assignment change away from someone.
            $prev = [];
            if (Schema::hasTable('matchmaking_timeline_events')) {
                DB::table('matchmaking_timeline_events')->whereIn('lead_id', $ids)->where('event_type', 'assignment_changed')
                    ->orderBy('created_at')->orderBy('id')->get(['lead_id', 'meta'])
                    ->each(function ($e) use (&$prev) {
                        $m = json_decode((string) $e->meta, true) ?: [];
                        if (! empty($m['from'])) {
                            $prev[$e->lead_id] = (int) $m['from'];
                        }
                    });
            }

            $changes = Schema::hasTable('lead_status_changes')
                ? DB::table('lead_status_changes')->whereIn('lead_id', $ids)->orderBy('changed_at')->orderBy('id')
                    ->get(['lead_id', 'to_status', 'assigned_to', 'changed_by', 'changed_at'])->groupBy('lead_id')
                : collect();
            $requests = Schema::hasTable('lead_close_requests')
                ? DB::table('lead_close_requests')->whereIn('lead_id', $ids)->where('state', 'approved')->orderBy('reviewed_at')
                    ->get(['lead_id', 'requested_by', 'reviewed_at'])->groupBy('lead_id')
                : collect();

            foreach ($leads as $lead) {
                $update = [];
                $list = $changes[$lead->id] ?? collect();

                if (empty($prev[$lead->id])) {
                    $held = $list->whereNotNull('assigned_to')->last();
                    if ($held && (int) $held->assigned_to !== (int) $lead->assigned_to) {
                        $prev[$lead->id] = (int) $held->assigned_to;
                    }
                }
                if (! empty($prev[$lead->id]) && (int) $prev[$lead->id] !== (int) $lead->assigned_to) {
                    $update['previous_assigned_to'] = $prev[$lead->id];
                }

                if (in_array($lead->status, $closing, true)) {
                    $close = $list->whereIn('to_status', $closing)->last();
                    $approved = ($requests[$lead->id] ?? collect())->last();
                    // The request the admin approved for this close (within a day of it).
                    if ($approved && (! $close || ! $close->changed_at || ! $approved->reviewed_at
                            || abs(strtotime($approved->reviewed_at) - strtotime($close->changed_at)) <= 86400)) {
                        $update['closed_by'] = (int) $approved->requested_by;
                    } elseif ($close && $close->changed_by) {
                        $update['closed_by'] = (int) $close->changed_by;
                    }
                }

                if ($update) {
                    DB::table('leads')->where('id', $lead->id)->update($update);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            foreach (['closed_by', 'previous_assigned_to'] as $col) {
                if (Schema::hasColumn('leads', $col)) {
                    $table->dropIndex(['' . $col]);
                    $table->dropColumn($col);
                }
            }
        });
    }
};
