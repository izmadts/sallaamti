<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// English text for challenges: the app in English showed the Urdu title,
// description and tick label (2 Dec 2026).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('challenges', function (Blueprint $table) {
            if (!Schema::hasColumn('challenges', 'description_en')) {
                $table->text('description_en')->nullable();
                $table->text('why_text_en')->nullable();
                $table->string('why_ref_en')->nullable();
                $table->string('checkin_label_en')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('challenges', function (Blueprint $table) {
            $table->dropColumn(['description_en', 'why_text_en', 'why_ref_en', 'checkin_label_en']);
        });
    }
};
