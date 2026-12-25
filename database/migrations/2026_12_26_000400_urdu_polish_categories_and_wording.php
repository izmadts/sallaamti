<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 26 Dec 2026: "mazeed chhaan been karo… Urdu properly aa rahi hai ya nahi".
// 1) Urdu for course/skill categories, levels, pagination and a few new lines
//    (insert-only, matched ignoring letter case like live MySQL).
// 2) Plainer Urdu for 11 machine-sounding rows, changed ONLY when the row still
//    holds the exact old text, so anything edited in the admin is left alone.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }

        $data = json_decode(file_get_contents(database_path('data/urdu_polish_2026_12_26.json')), true) ?: [];
        $now = now();

        $have = DB::table('translations')->where('locale', 'ur')->where('group', 'db')
            ->pluck('key')->map(fn ($k) => mb_strtolower($k))->flip();
        $insert = [];
        foreach ($data['new'] ?? [] as $key => $value) {
            if (! $have->has(mb_strtolower($key))) {
                $insert[] = ['locale' => 'ur', 'group' => 'db', 'key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now];
                $have->put(mb_strtolower($key), true);
            }
        }
        if ($insert) {
            DB::table('translations')->insertOrIgnore($insert);
        }

        foreach ($data['fix'] ?? [] as $key => $change) {
            DB::table('translations')->where('locale', 'ur')->where('group', 'db')
                ->where('key', $key)->where('value', $change['old'])
                ->update(['value' => $change['new'], 'updated_at' => $now]);
        }

        rescue(fn () => Translation::forgetCachedTranslations('ur'), null, false);
        rescue(fn () => \App\Support\TranslationKeyScanner::forget(), null, false);
    }

    public function down(): void
    {
        // Text change only; nothing to undo safely.
    }
};
