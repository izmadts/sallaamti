<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner, 29 Dec 2026: customer service (CR) checks the fee receipt and the
// profile ("Checked ✓" or "Problem" with a note); the admin gives the final
// Confirm + Verify. No foreign keys.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nikah_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('nikah_profiles', 'csr_check')) {
                $table->string('csr_check', 10)->nullable(); // ok | problem
                $table->string('csr_check_note', 500)->nullable();
                $table->unsignedBigInteger('csr_checked_by')->nullable();
                $table->timestamp('csr_checked_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('nikah_profiles', function (Blueprint $table) {
            foreach (['csr_check', 'csr_check_note', 'csr_checked_by', 'csr_checked_at'] as $col) {
                if (Schema::hasColumn('nikah_profiles', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
