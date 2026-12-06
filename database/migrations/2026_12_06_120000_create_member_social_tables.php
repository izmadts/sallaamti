<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Levels plan, Phase 2 (owner, 5 Dec 2026): public profile, follow, privacy,
// block and mute.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // null = the default for the member's gender (see MemberSocial::privacy()).
            $table->string('profile_visibility', 12)->nullable();   // everyone | followers | nobody
            $table->string('photo_visibility', 12)->nullable();     // everyone | followers | nobody
            $table->string('follow_policy', 12)->nullable();        // everyone | approval
            $table->boolean('show_achievements')->default(true);    // certificates, level, badges
            $table->boolean('show_donor_badges')->default(false);
        });

        Schema::create('member_follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follower_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('followed_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 10)->default('accepted'); // accepted | pending
            $table->timestamps();
            $table->unique(['follower_id', 'followed_id']);
            $table->index(['followed_id', 'status']);
        });

        Schema::create('member_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('target_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 6); // block | mute
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'target_id', 'kind']);
            $table->index('target_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_blocks');
        Schema::dropIfExists('member_follows');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['profile_visibility', 'photo_visibility', 'follow_policy', 'show_achievements', 'show_donor_badges']);
        });
    }
};
