<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner (21 Dec 2026, "CRM wala kaam kro"): a lead that came from a Facebook
// lead form keeps Meta's own lead id, so each stage the lead reaches in the
// admin (Contacted, Account Created, Profile Created, Verified) can be sent
// back to Meta (Conversions API for CRM). meta_crm_sent remembers which
// stages were already sent, so none is sent twice.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            if (! Schema::hasColumn('leads', 'meta_lead_id')) {
                $table->string('meta_lead_id', 32)->nullable()->index();
                $table->json('meta_crm_sent')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn(['meta_lead_id', 'meta_crm_sent']);
        });
    }
};
