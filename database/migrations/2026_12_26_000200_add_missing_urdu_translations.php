<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 26 Dec 2026: "Urdu tarjuma bana do… aasaan Urdu jo locally Pakistan mein
// boli jati hai… humanized". Fills every Urdu string the site was missing
// (Admin > Translations showed them as "missing"). Insert-only: a row that
// already has a value (for example one edited in the admin) is never touched.
// Safe to run twice.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }

        $rows = require database_path('seeders/data/translations_ur_2026_12_26.php');
        $now = now();

        $existing = DB::table('translations')
            ->where('locale', 'ur')
            ->where('group', 'db')
            ->pluck('value', 'key');

        $insert = [];
        foreach ($rows as $key => $value) {
            if (! $existing->has($key)) {
                $insert[] = ['locale' => 'ur', 'group' => 'db', 'key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now];
            } elseif (trim((string) $existing[$key]) === '') {
                DB::table('translations')->where('locale', 'ur')->where('group', 'db')->where('key', $key)
                    ->update(['value' => $value, 'updated_at' => $now]);
            }
        }

        foreach (array_chunk($insert, 200) as $chunk) {
            DB::table('translations')->insert($chunk);
        }

        rescue(fn () => Translation::forgetCachedTranslations('ur'), null, false);
        rescue(fn () => \App\Support\TranslationKeyScanner::forget(), null, false);
    }

    public function down(): void
    {
        // Kept on rollback: the text may have been edited in the admin since.
    }
};
