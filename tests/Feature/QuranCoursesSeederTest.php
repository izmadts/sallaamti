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
    expect(Course::count())->toBe(5)->and(Lesson::count())->toBe(59);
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
