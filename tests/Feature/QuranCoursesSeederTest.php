<?php

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\User;
use Database\Seeders\QuranCoursesSeeder;
use Illuminate\Support\Facades\Storage;

// Owner (5 Dec 2026): three bilingual Quran courses, each lesson with a PDF and
// a quiz, plus a final test; created hidden until a scholar reviews them.

test('the three quran courses are seeded hidden with a pdf and quiz per lesson', function () {
    Storage::fake('public');
    User::factory()->create();

    $this->seed(QuranCoursesSeeder::class);

    $expected = ['tawheed-quran-ki-roshni-mein' => 6, 'quran-ke-ahkam-kya-karein-kya-na-karein' => 6, 'adab-e-quran' => 8];
    foreach ($expected as $slug => $lessons) {
        $course = Course::where('slug', $slug)->firstOrFail();
        expect($course->is_published)->toBeFalse()
            ->and($course->completion_approved_at)->toBeNull()
            ->and($course->track)->toBe('quran')
            ->and($course->lessons()->count())->toBe($lessons)
            ->and($course->thumbnail)->toBe("courses/thumbnails/{$slug}-v2.png");
        Storage::disk('public')->assertExists($course->thumbnail);

        foreach ($course->lessons as $lesson) {
            Storage::disk('public')->assertExists($lesson->file_path);
            expect($lesson->content)->toContain('Quran.com')
                ->and(Quiz::where('lesson_id', $lesson->id)->first()->questions()->count())->toBe(3);
        }

        $final = Quiz::where('course_id', $course->id)->whereNull('lesson_id')->firstOrFail();
        expect($final->questions()->count())->toBe($lessons * 3);
        foreach ($final->questions as $q) {
            expect($q->options)->toHaveCount(4)->and($q->correct_option)->toBeGreaterThanOrEqual(0)->toBeLessThan(4);
        }
    }

    // Verse text comes from Quran.com, the hadith from Sunnah.com numbering.
    $l1 = Lesson::where('title', 'like', 'توحید کیا ہے؟%')->firstOrFail();
    $ayat = json_decode(file_get_contents(database_path('data/courses/_source/ayat.json')), true);
    expect($l1->content)->toContain($ayat['112:1']['arabic'])->toContain('https://quran.com/112/1');
    expect(Course::where('slug', 'adab-e-quran')->first()->lessons()->where('content', 'like', '%sunnah.com/bukhari:5027%')->exists())->toBeTrue();

    // An older cover of ours is replaced by the current one.
    Course::where('slug', 'tawheed-quran-ki-roshni-mein')->update(['thumbnail' => 'courses/thumbnails/tawheed-quran-ki-roshni-mein.png']);
    $this->seed(QuranCoursesSeeder::class);
    expect(Course::where('slug', 'tawheed-quran-ki-roshni-mein')->value('thumbnail'))->toBe('courses/thumbnails/tawheed-quran-ki-roshni-mein-v2.png');

    // Re-running refreshes without duplicating, and keeps a cover the admin uploaded.
    Course::where('slug', 'adab-e-quran')->update(['thumbnail' => 'courses/thumbnails/admin-upload.webp']);
    $this->seed(QuranCoursesSeeder::class);
    expect(Course::where('slug', 'adab-e-quran')->value('thumbnail'))->toBe('courses/thumbnails/admin-upload.webp');
    expect(Course::count())->toBe(15)->and(Lesson::count())->toBe(119); // + 10 new Quran courses of 6 lessons each (25 Dec)
});

// Owner (9 Dec 2026): two para-by-para courses with every command (451
// verses, 29 lessons) and every prohibition (229 verses, 10 lessons).
test('the para by para do and dont courses are seeded hidden with every verse', function () {
    Storage::fake('public');
    User::factory()->create();

    $this->seed(QuranCoursesSeeder::class);

    $ayat = json_decode(file_get_contents(database_path('data/courses/_source/ayat_dosdonts.json')), true);
    $list = json_decode(file_get_contents(database_path('data/courses/_source/dosdonts_list.json')), true);
    $expected = [
        'quran-ke-ahkam-kya-karein-para-ba-para' => ['lessons' => 29, 'verses' => $list['do'], 'final' => 29],
        'quran-ki-mamnuat-kya-na-karein-para-ba-para' => ['lessons' => 10, 'verses' => $list['dont'], 'final' => 30],
    ];
    expect(count($list['do']))->toBe(451)->and(count($list['dont']))->toBe(229);

    foreach ($expected as $slug => $e) {
        $course = Course::where('slug', $slug)->firstOrFail();
        expect($course->is_published)->toBeFalse()
            ->and($course->completion_approved_at)->toBeNull()
            ->and($course->category)->toBe('Quran Ahkam')
            ->and($course->lessons()->count())->toBe($e['lessons'])
            ->and($course->thumbnail)->toBe("courses/thumbnails/{$slug}-v2.png");
        Storage::disk('public')->assertExists($course->thumbnail);

        $html = '';
        foreach ($course->lessons as $lesson) {
            Storage::disk('public')->assertExists($lesson->file_path);
            $html .= $lesson->content;
            $questions = Quiz::where('lesson_id', $lesson->id)->first()->questions;
            expect($questions)->toHaveCount(3);
            foreach ($questions as $q) {
                expect($q->options)->toHaveCount(4)->and(count(array_unique($q->options)))->toBe(4);
            }
        }

        // Every listed verse is in the lessons, with its quran.com text.
        foreach ($e['verses'] as [$key]) {
            [$s, $v] = explode(':', $key);
            expect($html)->toContain("https://quran.com/{$s}/{$v}\"")
                ->toContain(htmlspecialchars($ayat[$key]['arabic'], ENT_QUOTES));
        }

        expect(Quiz::where('course_id', $course->id)->whereNull('lesson_id')->firstOrFail()->questions()->count())->toBe($e['final']);
    }
});

// Owner (25 Dec 2026): new Quran course "Surahs of Salah" (Al-Fatihah + the last ten surahs).
test('the surahs of salah course is seeded hidden with every verse from quran.com', function () {
    Storage::fake('public');
    User::factory()->create();

    $this->seed(QuranCoursesSeeder::class);

    $course = Course::where('slug', 'namaz-ki-suraton-ka-tarjuma')->firstOrFail();
    expect($course->is_published)->toBeFalse()
        ->and($course->track)->toBe('quran')
        ->and($course->lessons()->count())->toBe(6)
        ->and($course->quiz)->not->toBeNull();

    $ayat = json_decode(file_get_contents(database_path('data/courses/_source/ayat.json')), true);
    $all = $course->lessons()->pluck('content')->implode("\n");
    foreach (array_merge(['1:1', '1:7'], array_map(fn ($s) => "{$s}:1", range(105, 114))) as $key) {
        expect($all)->toContain(htmlspecialchars($ayat[$key]['arabic'], ENT_QUOTES))->toContain('https://quran.com/'.str_replace(':', '/', $key));
    }
    foreach (['bukhari:756', 'muslim:395', 'bukhari:5013', 'muslim:814', 'bukhari:5017'] as $h) {
        expect($all)->toContain("sunnah.com/{$h}");
    }
    foreach ($course->lessons as $lesson) {
        expect($lesson->file_path)->toBe("lessons/quran-courses/namaz-ki-suraton-ka-tarjuma/lesson-{$lesson->order}.pdf");
        Storage::disk('public')->assertExists($lesson->file_path);
    }
});

test('the ramadan and fasting course is seeded hidden with verses and bukhari references', function () {
    Storage::fake('public');
    User::factory()->create();

    $this->seed(QuranCoursesSeeder::class);

    $course = Course::where('slug', 'ramazan-aur-roza-quran-ki-roshni-mein')->firstOrFail();
    expect($course->is_published)->toBeFalse()->and($course->lessons()->count())->toBe(6)->and($course->quiz)->not->toBeNull();

    $ayat = json_decode(file_get_contents(database_path('data/courses/_source/ayat.json')), true);
    $all = $course->lessons()->pluck('content')->implode("\n");
    foreach (['2:183', '2:184', '2:185', '2:186', '2:187', '97:1', '97:3', '97:5'] as $key) {
        expect($all)->toContain(htmlspecialchars($ayat[$key]['arabic'], ENT_QUOTES));
    }
    foreach (['bukhari:8', 'bukhari:38', 'bukhari:1923', 'bukhari:1933', 'bukhari:2017', 'bukhari:2026'] as $h) {
        expect($all)->toContain("sunnah.com/{$h}");
    }
});

test('the nikah and family course is seeded hidden with verses and authentic hadith', function () {
    Storage::fake('public');
    User::factory()->create();

    $this->seed(QuranCoursesSeeder::class);

    $course = Course::where('slug', 'quran-mein-nikah-aur-khandan')->firstOrFail();
    expect($course->is_published)->toBeFalse()->and($course->lessons()->count())->toBe(6)->and($course->quiz)->not->toBeNull();

    $ayat = json_decode(file_get_contents(database_path('data/courses/_source/ayat.json')), true);
    $all = $course->lessons()->pluck('content')->implode("\n");
    foreach (['30:21', '4:1', '24:32', '2:221', '4:4', '25:74', '4:19', '17:23', '31:14', '66:6', '4:35', '4:128'] as $key) {
        expect($all)->toContain(htmlspecialchars($ayat[$key]['arabic'], ENT_QUOTES));
    }
    foreach (['bukhari:5063', 'bukhari:5090', 'bukhari:5971', 'bukhari:893', 'tirmidhi:3895'] as $h) {
        expect($all)->toContain("sunnah.com/{$h}");
    }
});

test('the duas from the quran course is seeded hidden with every dua verse and graded hadith', function () {
    Storage::fake('public');
    User::factory()->create();

    $this->seed(QuranCoursesSeeder::class);

    $course = Course::where('slug', 'quran-ki-duain')->firstOrFail();
    expect($course->is_published)->toBeFalse()->and($course->lessons()->count())->toBe(6)->and($course->quiz)->not->toBeNull();

    $ayat = json_decode(file_get_contents(database_path('data/courses/_source/ayat.json')), true);
    $all = $course->lessons()->pluck('content')->implode("\n");
    foreach (['40:60', '7:55', '2:201', '3:8', '7:23', '59:10', '2:286', '20:114', '20:25', '46:15', '14:40', '21:87', '21:83', '3:173'] as $key) {
        expect($all)->toContain(htmlspecialchars($ayat[$key]['arabic'], ENT_QUOTES));
    }
    foreach (['abudawud:1479', 'bukhari:6340', 'bukhari:6389', 'tirmidhi:3505'] as $h) {
        expect($all)->toContain("sunnah.com/{$h}");
    }
});

test('the words of the quran course shows each word with its quran.com meaning', function () {
    Storage::fake('public');
    User::factory()->create();

    $this->seed(QuranCoursesSeeder::class);

    $course = Course::where('slug', 'quran-ke-alfaz-samjhein')->firstOrFail();
    expect($course->is_published)->toBeFalse()->and($course->lessons()->count())->toBe(6)->and($course->quiz)->not->toBeNull();

    $words = json_decode(file_get_contents(database_path('data/courses/_source/words.json')), true);
    $all = $course->lessons()->pluck('content')->implode("\n");
    foreach (['1:1:1', '1:2:1', '1:5:2', '1:6:3', '112:1:4', '113:1:2', '2:201:8', '20:114:17', '2:43:2', '103:3:9'] as $k) {
        expect($all)->toContain(htmlspecialchars($words[$k]['ar'], ENT_QUOTES))->toContain(htmlspecialchars($words[$k]['ur'], ENT_QUOTES));
    }
    // quiz questions carry the real word, never the {w:...} placeholder
    $questions = \App\Models\QuizQuestion::whereIn('quiz_id', Quiz::where('course_id', $course->id)->pluck('id'))->pluck('question')->implode("\n");
    expect($questions)->not->toContain('{w:')->toContain($words['1:2:1']['ar']);
});

test('the advice of luqman course covers surah luqman 12 to 19 with sahih hadith', function () {
    Storage::fake('public');
    User::factory()->create();

    $this->seed(QuranCoursesSeeder::class);

    $course = Course::where('slug', 'luqman-ki-naseehatein')->firstOrFail();
    expect($course->is_published)->toBeFalse()->and($course->lessons()->count())->toBe(6)->and($course->quiz)->not->toBeNull();

    $ayat = json_decode(file_get_contents(database_path('data/courses/_source/ayat.json')), true);
    $all = $course->lessons()->pluck('content')->implode("\n");
    foreach (range(12, 19) as $v) {
        expect($all)->toContain(htmlspecialchars($ayat["31:{$v}"]['arabic'], ENT_QUOTES))->toContain("https://quran.com/31/{$v}");
    }
    foreach (['bukhari:32', 'bukhari:6114', 'muslim:91'] as $h) {
        expect($all)->toContain("sunnah.com/{$h}");
    }
});

test('the surah al-hujurat course covers its social verses with sahih hadith', function () {
    Storage::fake('public');
    User::factory()->create();

    $this->seed(QuranCoursesSeeder::class);

    $course = Course::where('slug', 'surah-hujurat-akhlaq-aur-muashra')->firstOrFail();
    expect($course->is_published)->toBeFalse()->and($course->lessons()->count())->toBe(6)->and($course->quiz)->not->toBeNull();

    $ayat = json_decode(file_get_contents(database_path('data/courses/_source/ayat.json')), true);
    $all = $course->lessons()->pluck('content')->implode("\n");
    foreach (['49:1', '49:6', '49:9', '49:10', '49:11', '49:12', '49:13', '49:15'] as $key) {
        expect($all)->toContain(htmlspecialchars($ayat[$key]['arabic'], ENT_QUOTES));
    }
    foreach (['bukhari:6018', 'bukhari:13', 'bukhari:6064', 'muslim:2589', 'muslim:2564'] as $h) {
        expect($all)->toContain("sunnah.com/{$h}");
    }
});

test('the stories of the quran course is built from quran verses only', function () {
    Storage::fake('public');
    User::factory()->create();

    $this->seed(QuranCoursesSeeder::class);

    $course = Course::where('slug', 'qasas-ul-quran-pichli-qaumon-ke-waqiat')->firstOrFail();
    expect($course->is_published)->toBeFalse()->and($course->lessons()->count())->toBe(6)->and($course->quiz)->not->toBeNull();

    $ayat = json_decode(file_get_contents(database_path('data/courses/_source/ayat.json')), true);
    $all = $course->lessons()->pluck('content')->implode("\n");
    foreach (['12:3', '12:111', '7:65', '41:15', '69:7', '7:73', '91:14', '18:10', '18:13', '28:77', '28:81', '85:8'] as $key) {
        expect($all)->toContain(htmlspecialchars($ayat[$key]['arabic'], ENT_QUOTES));
    }
});

test('the juz amma course quotes bayan ul quran from quran.com under the right verse', function () {
    Storage::fake('public');
    User::factory()->create();

    $this->seed(QuranCoursesSeeder::class);

    $course = Course::where('slug', 'juz-amma-mukhtasar-tafseer')->firstOrFail();
    expect($course->is_published)->toBeFalse()->and($course->lessons()->count())->toBe(6)->and($course->quiz)->not->toBeNull();

    $tafsir = json_decode(file_get_contents(database_path('data/courses/_source/tafsir.json')), true);
    $all = $course->lessons()->pluck('content')->implode("\n");
    foreach (['96:4', '93:3', '94:6', '95:4', '99:8', '101:6', '102:8', '103:3', '104:1', '100:6'] as $key) {
        $v = explode(':', $key)[1];
        $first = collect($tafsir[$key]['paragraphs'])->first(fn ($p) => str_starts_with($p, "آیت {$v}{") || str_starts_with($p, "آیت {$v} {"));
        expect($first)->not->toBeNull();
        expect($all)->toContain(htmlspecialchars($first, ENT_QUOTES))->toContain(htmlspecialchars($tafsir[$key]['source'], ENT_QUOTES));
    }
    // quran.com groups 96:1-3 with 95:8; that text must not appear under Al-Alaq
    $wrong = collect($tafsir['96:1']['paragraphs'])->first();
    expect($all)->not->toContain(htmlspecialchars($wrong, ENT_QUOTES));
});

test('the kids hifz course carries the ayat, the hadith link and the recitation audio', function () {
    Storage::fake('public');
    User::factory()->create();

    $this->seed(QuranCoursesSeeder::class);

    $course = Course::where('slug', 'bachon-ke-liye-chhoti-suratein-hifz')->firstOrFail();
    expect($course->is_published)->toBeFalse()->and($course->lessons()->count())->toBe(6)->and($course->quiz)->not->toBeNull();

    $ayat = json_decode(file_get_contents(database_path('data/courses/_source/ayat.json')), true);
    $audio = json_decode(file_get_contents(database_path('data/courses/_source/audio.json')), true);
    $all = $course->lessons()->pluck('content')->implode("\n");
    foreach (['1:1', '112:1', '113:1', '114:1', '108:1', '103:3'] as $key) {
        expect($all)->toContain(htmlspecialchars($ayat[$key]['arabic'], ENT_QUOTES));
    }
    foreach (['1', '112', '113', '114', '108', '103'] as $surah) {
        foreach ($audio[$surah] as $a) {
            expect($all)->toContain($a['url']);
        }
    }
    expect($all)->toContain('sunnah.com/bukhari:5027');
});
