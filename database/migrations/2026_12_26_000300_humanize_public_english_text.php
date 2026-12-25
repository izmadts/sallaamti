<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 26 Dec 2026: "English ka saare public pages ka content… robotic na
// lage, AI se generated na lage". 26 public lines were rewritten in the views;
// translation keys are the English text, so their Urdu goes in as new rows
// (insert-only, matched ignoring letter case like live MySQL). FAQ answers lose
// their long dashes. Safe to run twice.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('translations')) {
            $rows = json_decode(file_get_contents(database_path('data/humanized_en_ur_2026_12_26.json')), true) ?: [];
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
            rescue(fn () => \App\Support\TranslationKeyScanner::forget(), null, false);
        }

        if (Schema::hasTable('faqs')) {
            DB::table('faqs')->orderBy('id')->each(function ($faq) {
                $changes = [];
                foreach (['question_en', 'answer_en'] as $col) {
                    if (is_string($faq->$col) && str_contains($faq->$col, '—')) {
                        $text = preg_replace('/^(Yes|No)\s*—\s*/u', '$1, ', $faq->$col);
                        $changes[$col] = preg_replace('/\s*—\s*/u', ', ', $text);
                    }
                }
                foreach (['question_ur', 'answer_ur'] as $col) {
                    if (is_string($faq->$col) && str_contains($faq->$col, '—')) {
                        $changes[$col] = preg_replace('/\s*—\s*/u', '، ', $faq->$col);
                    }
                }
                if ($changes) {
                    DB::table('faqs')->where('id', $faq->id)->update($changes + ['updated_at' => now()]);
                }
            });
        }
    }

    public function down(): void
    {
        // Text change only; nothing to undo safely.
    }
};
