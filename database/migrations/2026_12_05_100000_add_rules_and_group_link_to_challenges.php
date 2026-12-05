<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner (5 Dec 2026): the challenge page shows its rules in Urdu and English
// together, plus a WhatsApp group link and the social follow icons.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('challenges', function (Blueprint $table) {
            if (!Schema::hasColumn('challenges', 'rules')) {
                $table->text('rules')->nullable();
                $table->text('rules_en')->nullable();
                $table->string('whatsapp_group_url', 500)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('challenges', function (Blueprint $table) {
            $table->dropColumn(['rules', 'rules_en', 'whatsapp_group_url']);
        });
    }
};
