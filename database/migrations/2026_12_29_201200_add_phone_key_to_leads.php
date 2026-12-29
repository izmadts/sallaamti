<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// NC smart search (owner, 29 Dec 2026): the last 10 digits of a lead's
// phone, indexed, so any way of typing the number finds the lead, and the
// one-lead-per-person check no longer reads the whole table. Filled for old
// leads here (and by `php artisan leads:phone-keys`); Lead::saving keeps it
// up to date. No foreign key (live DB rule).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('leads')) {
            return;
        }
        if (! Schema::hasColumn('leads', 'phone_key')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->string('phone_key', 10)->nullable()->after('phone')->index();
            });
        }
        \App\Support\LeadSearch::fillPhoneKeys();
    }

    public function down(): void
    {
        if (Schema::hasColumn('leads', 'phone_key')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->dropIndex(['phone_key']);
                $table->dropColumn('phone_key');
            });
        }
    }
};
