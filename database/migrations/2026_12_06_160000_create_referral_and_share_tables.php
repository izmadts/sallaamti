<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Referral and share stars (levels plan, owner decisions 13 and 14, 5 Dec 2026).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('referral_code', 12)->nullable()->unique();
            $table->foreignId('referred_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // One row per new person who opened a member's shared link.
        Schema::create('share_opens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sharer_id')->constrained('users')->cascadeOnDelete();
            $table->string('visitor', 64); // a cookie id for the browser or app device
            $table->date('day');
            $table->timestamp('created_at')->nullable();
            $table->unique(['sharer_id', 'visitor']);
            $table->index(['sharer_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('share_opens');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referred_by');
            $table->dropUnique(['referral_code']);
            $table->dropColumn('referral_code');
        });
    }
};
