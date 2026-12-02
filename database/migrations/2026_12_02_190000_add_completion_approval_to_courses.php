<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner (2 Dec 2026): a short admin approval per course (Quran / self-paced /
// digital skills) before anyone can complete it or request its certificate,
// so an empty or half-built course can never be "completed".
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            if (!Schema::hasColumn('courses', 'completion_approved_at')) {
                $table->timestamp('completion_approved_at')->nullable();
                $table->foreignId('completion_approved_by')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        // Courses that already have lessons keep working as today; empty
        // ones stay closed until an admin approves them.
        DB::table('courses')
            ->whereNull('completion_approved_at')
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('lessons')->whereColumn('lessons.course_id', 'courses.id'))
            ->update(['completion_approved_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('completion_approved_by');
            $table->dropColumn('completion_approved_at');
        });
    }
};
