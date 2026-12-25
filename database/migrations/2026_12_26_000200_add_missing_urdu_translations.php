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

        // Live MySQL compares keys case-insensitively (":percent% Match" and
        // ":percent% match" are the same row there), so match on lower case and
        // send each key only once. insertOrIgnore skips any row the unique index
        // still sees as a duplicate (e.g. one added by an earlier, half-finished run).
        $existingLower = [];
        foreach ($existing as $k => $v) {
            $existingLower[mb_strtolower((string) $k)] = $v;
        }

        $insert = [];
        $seen = [];
        foreach ($rows as $key => $value) {
            $lower = mb_strtolower((string) $key);
            if (isset($seen[$lower])) {
                continue;
            }
            $seen[$lower] = true;

            if (! array_key_exists($lower, $existingLower)) {
                $insert[] = ['locale' => 'ur', 'group' => 'db', 'key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now];
            } elseif (trim((string) $existingLower[$lower]) === '') {
                DB::table('translations')->where('locale', 'ur')->where('group', 'db')->where('key', $key)
                    ->where(fn ($q) => $q->whereNull('value')->orWhere('value', ''))
                    ->update(['value' => $value, 'updated_at' => $now]);
            }
        }

        foreach (array_chunk($insert, 200) as $chunk) {
            DB::table('translations')->insertOrIgnore($chunk);
        }

        rescue(fn () => Translation::forgetCachedTranslations('ur'), null, false);
        rescue(fn () => \App\Support\TranslationKeyScanner::forget(), null, false);
    }

    public function down(): void
    {
        // Kept on rollback: the text may have been edited in the admin since.
    }
};
