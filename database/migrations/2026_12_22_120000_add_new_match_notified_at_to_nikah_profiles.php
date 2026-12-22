<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner, 22 Dec 2026: when a profile is verified, members of the opposite
// gender in that city whose preferences fit (both ways) are told at once.
// This marks a profile as announced, so it is never announced twice (for
// example after being rejected and verified again).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nikah_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('nikah_profiles', 'new_match_notified_at')) {
                $table->timestamp('new_match_notified_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('nikah_profiles', function (Blueprint $table) {
            $table->dropColumn('new_match_notified_at');
        });
    }
};
