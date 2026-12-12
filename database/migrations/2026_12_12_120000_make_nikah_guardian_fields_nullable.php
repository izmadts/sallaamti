<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The shared nikah wizard (12 Dec 2026) asks for the guardian on step 3, but
// the apps save the profile from step 1 on. The fields stay required in
// validation; only the columns allow a profile that is still being filled in.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nikah_profiles', function (Blueprint $table) {
            $table->string('guardian_name')->nullable()->change();
            $table->string('guardian_contact')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Left nullable: rows saved without a guardian would block the revert.
    }
};
