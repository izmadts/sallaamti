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
    expect(Course::count())->toBe(3)->and(Lesson::count())->toBe(20);
});
