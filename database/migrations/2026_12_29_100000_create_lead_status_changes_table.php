<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner, 29 Dec 2026: the NC dashboard counts per period (today, this week,
// last month...): how many leads became Registered, Profile · Payment
// Pending, Verified... in that period, for the counselor who held them.
// One row per status change. No foreign keys (live database, errno 150).
// Old changes are filled in from the lead timeline (App\Support\LeadHistoryBackfill).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_status_changes')) {
            Schema::create('lead_status_changes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('lead_id')->index();
                $table->string('from_status', 30)->nullable();
                $table->string('to_status', 30)->index();
                // The counselor who held the lead at that moment.
                $table->unsignedBigInteger('assigned_to')->nullable()->index();
                $table->unsignedBigInteger('changed_by')->nullable();
                $table->timestamp('changed_at')->index();
                $table->boolean('backfilled')->default(false);

                $table->index(['assigned_to', 'to_status', 'changed_at']);
            });
        }

        rescue(fn () => \App\Support\LeadHistoryBackfill::run(), null, true);
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_status_changes');
    }
};
