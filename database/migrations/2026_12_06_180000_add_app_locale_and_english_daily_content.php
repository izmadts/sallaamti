<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// English and Urdu for the new features (owner, 6 Dec 2026): the language
// the member uses the app in (so pushes come in that language), and an
// English translation for today's verse or hadith.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('app_locale', 5)->nullable();
        });
        Schema::table('daily_contents', function (Blueprint $table) {
            $table->text('translation_en')->nullable()->after('translation');
            $table->string('reference_en')->nullable()->after('reference');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('app_locale'));
        Schema::table('daily_contents', fn (Blueprint $table) => $table->dropColumn(['translation_en', 'reference_en']));
    }
};
