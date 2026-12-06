<?php

namespace Database\Seeders;

use App\Models\DailyContent;
use Illuminate\Database\Seeder;

// Today's verse (owner, 7 Dec 2026): 73 verses (83 ayat, some in short
// runs like 94:5-6) on character, rights, fear of Allah, glad tidings, do's
// and don'ts, parents, kindness to people, trade, health, knowledge, the
// Quran, the Hereafter, Paradise and Hell.
//
// The text comes from database/data/daily_ayat/ayat.json, built by
// _source/fetch.cjs + build.cjs straight from api.quran.com and checked
// again with _source/verify.cjs (0 mismatches): Uthmani Arabic, Urdu by
// Fateh Muhammad Jalandhari (234), English by Saheeh International (20).
// Nothing was typed by hand.
//
// Run on deploy: php artisan db:seed --class=DailyAyatSeeder --force
// Safe to re-run: an entry already there (same reference) is left alone, and
// entries the admin added are never touched.
class DailyAyatSeeder extends Seeder
{
    public function run(): void
    {
        $rows = json_decode(file_get_contents(database_path('data/daily_ayat/ayat.json')), true);
        $added = 0;
        foreach ($rows as $r) {
            $reference = $r['reference_ur'] . '، ترجمہ: فتح محمد جالندھری';
            if (DailyContent::where('type', 'ayah')->where('reference', $reference)->exists()) {
                continue;
            }
            DailyContent::create([
                'type' => 'ayah',
                'arabic_text' => $r['arabic'],
                'translation' => $r['urdu'],
                'translation_en' => $r['english'],
                'reference' => $reference,
                'reference_en' => $r['reference_en'] . ', translation: Saheeh International',
                'is_active' => true,
            ]);
            $added++;
        }
        $this->command?->info("Daily verses added: {$added}");
    }
}
