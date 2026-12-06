<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Levels plan, part 2 (owner, 5 Dec 2026): the daily tasks a member did,
// one row per task per day (Pakistan time). Stars and the streak are
// worked out from these rows.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_daily_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('task', 30);
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'day', 'task']);
            $table->index(['user_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_daily_tasks');
    }
};
