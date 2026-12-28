<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 29 Dec 2026: "Wrong Number" and "Not Interested" are removed as
// lead statuses (website and both apps). Leads in them become Closed; the old
// status stays on the timeline and in the status history, and pending close
// requests for them ask for Closed with the old status in front of the reason.
return new class extends Migration
{
    private const RETIRED = ['not_interested' => 'Not Interested', 'number_not_valid' => 'Wrong Number'];

    public function up(): void
    {
        if (! Schema::hasTable('leads')) {
            return;
        }
        $now = now();

        foreach (self::RETIRED as $key => $label) {
            DB::table('leads')->where('status', $key)->orderBy('id')
                ->select('id', 'assigned_to', 'nikah_profile_id')
                ->chunkById(500, function ($leads) use ($key, $label, $now) {
                    $ids = $leads->pluck('id')->all();
                    DB::table('leads')->whereIn('id', $ids)->update(['status' => 'closed', 'updated_at' => $now]);

                    if (Schema::hasTable('matchmaking_timeline_events')) {
                        DB::table('matchmaking_timeline_events')->insert($leads->map(fn ($l) => [
                            'lead_id' => $l->id,
                            'nikah_profile_id' => $l->nikah_profile_id,
                            'event_type' => 'status_changed',
                            'description' => 'Status changed from "' . $label . '" to Closed (the ' . $label . ' status was removed; reason: ' . $label . ').',
                            'created_at' => $now,
                        ])->all());
                    }
                    if (Schema::hasTable('lead_status_changes')) {
                        DB::table('lead_status_changes')->insert($leads->map(fn ($l) => [
                            'lead_id' => $l->id,
                            'from_status' => $key,
                            'to_status' => 'closed',
                            'assigned_to' => $l->assigned_to,
                            'changed_by' => null,
                            'changed_at' => $now,
                            'backfilled' => false,
                        ])->all());
                    }
                }, 'id');

            if (Schema::hasTable('lead_close_requests')) {
                DB::table('lead_close_requests')->where('to_status', $key)->orderBy('id')->get(['id', 'reason', 'state'])
                    ->each(function ($r) use ($label) {
                        $update = ['to_status' => 'closed'];
                        if ($r->state === 'pending' && ! str_starts_with((string) $r->reason, $label)) {
                            $update['reason'] = trim($label . ': ' . $r->reason, ': ');
                        }
                        DB::table('lead_close_requests')->where('id', $r->id)->update($update);
                    });
            }
        }
    }

    public function down(): void
    {
    }
};
