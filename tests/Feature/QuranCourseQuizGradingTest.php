<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\User;
use App\Services\QuizGrader;
use Database\Seeders\QuranCoursesSeeder;
use Illuminate\Support\Facades\Storage;

// Owner (6 Dec 2026): right answers on the Tawheed lesson 1 quiz scored 0.

function tawheedLessonOne(): array
{
    Storage::fake('public');
    User::factory()->create();
    test()->seed(QuranCoursesSeeder::class);
    $course = Course::where('slug', 'tawheed-quran-ki-roshni-mein')->firstOrFail();
    $course->forceFill(['is_published' => true, 'completion_approved_at' => now()])->save();
    $lesson = Lesson::where('course_id', $course->id)->where('order', 1)->firstOrFail();
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    Enrollment::create(['user_id' => $u->id, 'course_id' => $course->id]);

    return [$lesson, $u];
}

test('right answers on the website score 100 and pass the lesson', function () {
    [$lesson, $u] = tawheedLessonOne();
    $answers = $lesson->quiz->questions->mapWithKeys(fn ($q) => [$q->id => (string) $q->correct_option])->all();

    $this->actingAs($u)->post(route('lesson.quiz.submit', $lesson), ['answers' => $answers])->assertRedirect();

    $attempt = QuizAttempt::latest('id')->first();
    expect($attempt->score_percentage)->toBe(100)->and($attempt->passed)->toBeTrue();
});

test('right answers in the app score 100', function () {
    [$lesson, $u] = tawheedLessonOne();
    $answers = $lesson->quiz->questions->mapWithKeys(fn ($q) => [$q->id => $q->correct_option])->all();

    $this->actingAs($u, 'sanctum')->postJson(route('api.v1.learning.lessons.quiz.submit', $lesson), ['answers' => $answers])->assertSuccessful();

    expect(QuizAttempt::latest('id')->first()->score_percentage)->toBe(100);
});

test('the grader works when the database hands correct_option back as a string', function () {
    [$lesson, $u] = tawheedLessonOne();
    $quiz = $lesson->quiz;
    $quiz->setRelation('questions', $quiz->questions->map(function (QuizQuestion $q) {
        $raw = $q->getAttributes();
        $raw['correct_option'] = (string) $raw['correct_option'];

        return (new QuizQuestion)->setRawAttributes($raw, true);
    }));
    $answers = $quiz->questions->mapWithKeys(fn ($q) => [$q->id => $q->getAttributes()['correct_option']])->all();

    expect(QuizGrader::grade($quiz, $answers, $u)->score_percentage)->toBe(100);
});
