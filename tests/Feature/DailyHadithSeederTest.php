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

test('the verse seeder adds each verse once, Arabic exactly as fetched from quran.com', function () {
    $this->seed(\Database\Seeders\DailyAyatSeeder::class);
    $this->seed(\Database\Seeders\DailyAyatSeeder::class);
    expect(DailyContent::where('type', 'ayah')->count())->toBe(73)
        ->and(DailyContent::where('type', 'ayah')->whereNull('translation_en')->count())->toBe(0);
    $json = collect(json_decode(file_get_contents(database_path('data/daily_ayat/ayat.json')), true))->keyBy('key');
    $row = DailyContent::where('reference_en', 'like', 'Surah Ash-Sharh (94), verses 5-6%')->first();
    expect($row->arabic_text)->toBe($json['94:5-6']['arabic']);
});

test('a verse one day, a hadith the next', function () {
    $this->seed(\Database\Seeders\DailyHadithSeeder::class);
    $this->seed(\Database\Seeders\DailyAyatSeeder::class);
    \Illuminate\Support\Carbon::setTestNow('2026-12-08 10:00');
    $a = DailyContent::forToday()->type;
    \Illuminate\Support\Carbon::setTestNow('2026-12-09 10:00');
    $b = DailyContent::forToday()->type;
    \Illuminate\Support\Carbon::setTestNow();
    expect([$a, $b])->toEqualCanonicalizing(['ayah', 'hadith']);
});
