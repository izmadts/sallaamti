<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 25 Dec 2026: once the office has given a lead to a counselor, the
// member can't move to another counselor (or back to self-service) from the
// app or website on their own. The switch waits here for the admin.
// No foreign keys: they fail on the live database (errno 150).
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('counselor_change_requests') && DB::table('counselor_change_requests')->count() === 0) {
            Schema::drop('counselor_change_requests');
        }
        if (Schema::hasTable('counselor_change_requests')) {
            return;
        }

        Schema::create('counselor_change_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->unsignedBigInteger('member_id')->index();
            $table->unsignedBigInteger('from_counselor_id')->nullable()->index();
            // null = the member wants to go back to self-service
            $table->unsignedBigInteger('to_counselor_id')->nullable();
            // pending | approved | rejected | cancelled
            $table->string('state', 20)->default('pending')->index();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['lead_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counselor_change_requests');
    }
};
