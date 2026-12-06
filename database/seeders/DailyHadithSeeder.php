<?php

namespace Database\Seeders;

use App\Models\DailyContent;
use Illuminate\Database\Seeder;

// Today's hadith (owner, 7 Dec 2026): 61 hadith from Sahih al-Bukhari and
// Sahih Muslim on character, rights, fear of Allah, glad tidings, do's and
// don'ts, parents, kindness to people, trade, health, the value of Islamic
// and Quranic learning, the Hereafter, Paradise and Hell.
//
// The text comes from database/data/daily_hadith/hadith.json, built by
// _source/fetch.cjs + build.cjs straight from the open hadith-api dataset
// (matched to sunnah.com numbers): nothing was typed by hand. The Arabic is
// the Prophet's words without the chain of narrators; Urdu and English are
// the dataset's translations, whole.
//
// Run on deploy: php artisan db:seed --class=DailyHadithSeeder --force
// Safe to re-run: an entry already there (same reference) is left alone, and
// entries the admin added are never touched.
class DailyHadithSeeder extends Seeder
{
    public function run(): void
    {
        $rows = json_decode(file_get_contents(database_path('data/daily_hadith/hadith.json')), true);
        $added = 0;
        foreach ($rows as $r) {
            $exists = DailyContent::where('type', 'hadith')->where('reference', $r['reference_ur'])->exists();
            if ($exists) {
                continue;
            }
            DailyContent::create([
                'type' => 'hadith',
                'arabic_text' => $r['arabic'],
                'translation' => $r['urdu'],
                'translation_en' => $r['english'],
                'reference' => $r['reference_ur'],
                'reference_en' => $r['reference_en'],
                'is_active' => true,
            ]);
            $added++;
        }
        $this->command?->info("Daily hadith added: {$added}");
    }
}
