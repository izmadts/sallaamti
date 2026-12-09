<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner (9 Dec 2026): show each member's level on their picture everywhere in
// the app (Wall, comments, profiles, lists). Working the level out means about
// twenty queries per member, too slow for a feed, so the highest level a
// member has reached is kept here. MemberJourney::for() raises it; it never
// goes down. Fill it once after deploy: php artisan journey:sync-levels
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'journey_level')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedSmallInteger('journey_level')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'journey_level')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('journey_level');
            });
        }
    }
};
