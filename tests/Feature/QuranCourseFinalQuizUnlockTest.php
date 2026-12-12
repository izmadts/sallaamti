<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\User;
use Database\Seeders\QuranCoursesSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

// Owner (12 Dec 2026): after passing every lesson quiz in the app, the final
// quiz and certificate stayed locked on an approved course.

afterEach(function () {
    // The PDO connection outlives the test; don't leak string fetches into others.
    DB::connection()->getPdo()->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false);
});

test('passing every lesson quiz in the app unlocks the final quiz', function () {
    Storage::fake('public');
    User::factory()->create();
    $this->seed(QuranCoursesSeeder::class);

    $course = Course::where('slug', 'tawheed-quran-ki-roshni-mein')->firstOrFail();
    $course->forceFill(['is_published' => true, 'completion_approved_at' => now()])->save();
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    Enrollment::create(['user_id' => $u->id, 'course_id' => $course->id]);

    foreach ($course->lessons as $lesson) {
        $quiz = Quiz::where('lesson_id', $lesson->id)->first();
        $answers = $quiz->questions->mapWithKeys(fn ($q) => [(string) $q->id => $q->correct_option])->all();
        $this->actingAs($u, 'sanctum')
            ->postJson(route('api.v1.learning.lessons.quiz.submit', $lesson), ['answers' => $answers])
            ->assertSuccessful()->assertJsonPath('attempt.passed', true);
    }

    // Production MySQL hands plucked foreign keys back as strings ("12"), while
    // Eloquent casts $lesson->id to int. Make SQLite do the same.
    DB::connection()->getPdo()->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);

    $show = $this->actingAs($u, 'sanctum')->getJson("/api/v1/learning/courses/{$course->id}")->assertOk();
    $show->assertJsonPath('completion_open', true)
        ->assertJsonPath('final_quiz_unlocked', true);
    foreach ($show->json('lessons') as $lesson) {
        expect($lesson['is_completed'])->toBeTrue();
        expect($lesson['quiz']['passed'])->toBeTrue();
    }

    $this->actingAs($u, 'sanctum')->getJson("/api/v1/learning/courses/{$course->id}/quiz")->assertOk();

    $card = collect($this->actingAs($u, 'sanctum')
        ->getJson('/api/v1/learning/courses?track='.urlencode($course->track))
        ->assertOk()->json('courses'))->firstWhere('id', $course->id);
    expect($card['is_enrolled'])->toBeTrue();
});
