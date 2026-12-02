<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Trends & Challenges (owner, 2 Dec 2026): members join a challenge (e.g. Rijal
// al-Fajr: 40 days of Fajr in congregation), tick it once a day inside its time
// window, and keep a streak. Worship counts stay private to the member; only
// community totals are ever public (see Challenge::counters()).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('challenges', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('title_en')->nullable();
            $table->text('description')->nullable();
            $table->text('why_text')->nullable();
            $table->string('why_ref')->nullable();
            $table->string('cover_path')->nullable();
            $table->string('category', 30)->default('trend');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedSmallInteger('target_days')->default(40);
            $table->string('window_type', 10)->default('any'); // any | fajr | custom
            $table->time('window_start')->nullable();
            $table->time('window_end')->nullable();
            $table->string('checkin_label')->nullable();
            $table->boolean('is_worship')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('challenge_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('joined_at');
            $table->unsignedSmallInteger('days_done')->default(0);
            $table->unsignedSmallInteger('current_streak')->default(0);
            $table->unsignedSmallInteger('best_streak')->default(0);
            $table->date('last_checkin_on')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('source', 10)->default('app');
            $table->timestamps();
            $table->unique(['challenge_id', 'user_id']);
        });

        Schema::create('challenge_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_participant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('challenge_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('source', 10)->default('app');
            $table->timestamps();
            $table->unique(['challenge_participant_id', 'day']);
            $table->index(['challenge_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('challenge_checkins');
        Schema::dropIfExists('challenge_participants');
        Schema::dropIfExists('challenges');
    }
};
