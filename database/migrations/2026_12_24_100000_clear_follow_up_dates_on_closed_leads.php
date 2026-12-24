<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Owner, 24 Dec 2026: closed leads (Closed / Not Interested / Wrong Number /
// Verified) keep no follow-up date. Lead::booted() clears it from now on;
// this clears the dates already stored on such leads.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('leads')
            ->whereIn('status', ['verified', 'not_interested', 'number_not_valid', 'closed'])
            ->whereNotNull('next_follow_up_at')
            ->update(['next_follow_up_at' => null]);
    }

    public function down(): void
    {
        // The old dates are not kept; nothing to restore.
    }
};
