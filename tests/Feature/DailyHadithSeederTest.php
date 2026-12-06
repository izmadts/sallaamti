<?php

use App\Models\DailyContent;
use Database\Seeders\DailyHadithSeeder;

// The daily hadith seeder (owner, 7 Dec 2026): Bukhari and Muslim only,
// Urdu and English, safe to run twice.
test('the seeder adds the hadith once, in both languages, from Bukhari and Muslim only', function () {
    $this->seed(DailyHadithSeeder::class);
    $n = DailyContent::where('type', 'hadith')->count();
    expect($n)->toBe(61);
    $this->seed(DailyHadithSeeder::class);
    expect(DailyContent::where('type', 'hadith')->count())->toBe(61);

    $refs = DailyContent::pluck('reference_en');
    expect($refs->every(fn ($r) => str_starts_with($r, 'Sahih al-Bukhari ') || str_starts_with($r, 'Sahih Muslim ')))->toBeTrue();
    expect(DailyContent::whereNull('translation')->orWhereNull('translation_en')->count())->toBe(0);
    // Arabic exactly as in the data file (never typed by hand, not even in a test).
    $json = collect(json_decode(file_get_contents(database_path('data/daily_hadith/hadith.json')), true))->keyBy('reference_en');
    expect(DailyContent::where('reference_en', 'Sahih al-Bukhari 5027')->value('arabic_text'))->toBe($json['Sahih al-Bukhari 5027']['arabic']);
});
