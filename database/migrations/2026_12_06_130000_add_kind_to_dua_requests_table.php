<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Wall (levels plan, owner 5 Dec 2026): a member's post is a "General" post
// by default; "Dua" becomes a kind (and a filter). Milestone = an automatic
// post such as "Ahmed finished a course". Existing posts stay duas.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dua_requests', function (Blueprint $table) {
            $table->string('kind', 12)->default('dua')->after('user_id'); // general | dua | milestone
            $table->index(['kind', 'status']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('share_milestones')->default(true); // automatic posts on the Wall
        });
    }

    public function down(): void
    {
        Schema::table('dua_requests', function (Blueprint $table) {
            $table->dropIndex(['kind', 'status']);
            $table->dropColumn('kind');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('share_milestones');
        });
    }
};
