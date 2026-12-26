<?php

use App\Models\Translation;
use App\Support\TranslationKeyScanner;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 26 Dec 2026: one kind of Wall post (no separate dua). Urdu for the two
// new lines; insert-only (matched ignoring letter case), admin edits are kept.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'Member posts' => 'ممبرز کی پوسٹس',
            'Write something or add a photo.' => 'کچھ لکھیں یا تصویر لگائیں۔',
        ];
        $have = DB::table('translations')->where('locale', 'ur')->where('group', 'db')
            ->pluck('key')->map(fn ($k) => mb_strtolower($k))->flip();
        $now = now();
        $insert = [];
        foreach ($rows as $key => $value) {
            if (! $have->has(mb_strtolower($key))) {
                $insert[] = ['locale' => 'ur', 'group' => 'db', 'key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        if ($insert) {
            DB::table('translations')->insertOrIgnore($insert);
        }
        rescue(fn () => Translation::forgetCachedTranslations('ur'), null, false);
        rescue(fn () => TranslationKeyScanner::forget(), null, false);
    }

    public function down(): void
    {
        // Text only; nothing to undo safely.
    }
};
