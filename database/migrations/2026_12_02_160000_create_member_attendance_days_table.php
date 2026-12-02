<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// «حاضری»: one row per member per Pakistan date they opened the app/site
// (owner, 2 Dec 2026: levels + stars so members keep coming back).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_attendance_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('source', 10)->default('app');
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_attendance_days');
    }
};
