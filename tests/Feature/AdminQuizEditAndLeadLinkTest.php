<?php

use App\Models\Course;
use App\Models\Lead;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\User;

// Owner (6 Dec 2026): admin can correct an existing quiz question, deleting
// a lesson quiz question no longer fails, and a lead's name is a real link.

function quizAdmin(): User
{
    test()->seed(\Database\Seeders\RoleSeeder::class);
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->assignRole('admin');

    return $admin;
}

test('admin edits a lesson quiz question and can delete one', function () {
    $admin = quizAdmin();
    $course = Course::create(['title' => 'C', 'slug' => 'c-' . uniqid(), 'is_published' => false, 'created_by' => $admin->id]);
    $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'L1', 'content' => 'x', 'order' => 1]);
    $quiz = Quiz::create(['lesson_id' => $lesson->id, 'title' => 'Q', 'passing_percentage' => 70]);
    $q = QuizQuestion::create(['quiz_id' => $quiz->id, 'question' => 'Old?', 'options' => ['A', 'B', 'C', 'D'], 'correct_option' => 0, 'order' => 1]);

    $this->actingAs($admin)->get(route('admin.lessons.quiz.edit', $lesson))->assertOk()->assertSee('Save Question');

    $this->actingAs($admin)->from(route('admin.lessons.quiz.edit', $lesson))
        ->put(route('admin.quiz.questions.update', $q), ['question' => 'New?', 'options' => ['A', '', 'C2', 'D'], 'correct_option' => 2])
        ->assertRedirect(route('admin.lessons.quiz.edit', $lesson));

    $q->refresh();
    expect($q->question)->toBe('New?')->and($q->options)->toBe(['A', 'C2', 'D'])->and($q->correct_option)->toBe(1);

    // A blank correct option is refused.
    $this->actingAs($admin)->from(route('admin.lessons.quiz.edit', $lesson))
        ->put(route('admin.quiz.questions.update', $q), ['question' => 'X', 'options' => ['A', 'B', '', ''], 'correct_option' => 3])
        ->assertSessionHasErrors('options');

    $this->actingAs($admin)->from(route('admin.lessons.quiz.edit', $lesson))
        ->delete(route('admin.quiz.questions.destroy', $q))
        ->assertRedirect(route('admin.lessons.quiz.edit', $lesson));
    expect(QuizQuestion::count())->toBe(0);
});

test('the lead name is a link to the lead', function () {
    $admin = quizAdmin();
    $lead = Lead::create(['name' => 'Link Lead', 'created_by' => $admin->id]);

    $this->actingAs($admin)->get(route('admin.leads.index'))->assertOk()
        ->assertSee('href="' . route('admin.leads.show', $lead) . '"', false);
});
