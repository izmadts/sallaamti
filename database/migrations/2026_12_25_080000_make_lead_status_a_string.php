<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Live log, 24 Dec 2026: "Data truncated for column 'status'" whenever a
// counselor saved a lead as Contacted ('reached') or No WhatsApp
// ('no_whatsapp'). Those two statuses came in on 30 Nov (abaca37) without
// widening the MySQL ENUM, and the SQLite test database has no ENUM, so the
// tests never saw it. The status column becomes a plain string: the
// allowed values already live in Lead::STATUSES and every form validates
// against them, so a new status never needs a schema change again.
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return; // SQLite test DB: status is already a plain string there
        }

        DB::statement("ALTER TABLE leads MODIFY status VARCHAR(30) NOT NULL DEFAULT 'new'");
    }

    public function down(): void
    {
        // Left as a string: turning it back into the old ENUM would fail on
        // every lead already saved as Contacted or No WhatsApp.
    }
};
