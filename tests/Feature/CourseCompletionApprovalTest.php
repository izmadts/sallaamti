<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;

// Owner (2 Dec 2026): an admin approves a course as ready before anyone can
// complete it or request its certificate; an empty course can never be
// "completed".

function approvalCourse(array $o = []): Course
{
    return Course::create(array_merge(['title' => 'C ' . uniqid(), 'slug' => 'c-' . uniqid(), 'is_published' => true, 'created_by' => User::factory()->create()->id], $o));
}

function enrolledMember(Course $course): User
{
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    Enrollment::create(['user_id' => $u->id, 'course_id' => $course->id]);

    return $u;
}

test('an empty course is never complete and its certificate stays closed', function () {
    $course = approvalCourse();
    $course->forceFill(['completion_approved_at' => now()])->save(); // even if marked approved
    $u = enrolledMember($course);

    expect($course->isCompletionOpen())->toBeFalse();
    expect($course->allLessonsCompletedAndPassedBy($u))->toBeFalse();
    expect($course->isCertificateEligibleFor($u))->toBeFalse();

    $this->actingAs($u, 'sanctum')->postJson("/api/v1/learning/courses/{$course->id}/certificate")
        ->assertForbidden()->assertJsonPath('message', Course::NOT_OPEN_MESSAGE);
    $this->actingAs($u, 'sanctum')->getJson("/api/v1/learning/courses/{$course->id}")
        ->assertOk()->assertJsonPath('completion_open', false);
});

test('a finished course opens only after the admin approval', function () {
    $course = approvalCourse();
    $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'L1', 'content' => 'x', 'order' => 1]);
    $u = enrolledMember($course);
    LessonProgress::create(['user_id' => $u->id, 'lesson_id' => $lesson->id, 'completed_at' => now()]);

    expect($course->isCertificateEligibleFor($u))->toBeFalse();
    $this->actingAs($u, 'sanctum')->postJson("/api/v1/learning/courses/{$course->id}/certificate")->assertForbidden();

    $course->forceFill(['completion_approved_at' => now()])->save();

    expect($course->fresh()->isCertificateEligibleFor($u))->toBeTrue();
    $this->actingAs($u, 'sanctum')->postJson("/api/v1/learning/courses/{$course->id}/certificate")
        ->assertCreated()->assertJsonPath('certificate.status', 'pending');
});

test('admin approves from the course edit page; a course without lessons cannot be approved', function () {
    $this->seed(\Database\Seeders\RoleSeeder::class);
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->assignRole('admin');
    $empty = approvalCourse();
    $ready = approvalCourse();
    Lesson::create(['course_id' => $ready->id, 'title' => 'L1', 'content' => 'x', 'order' => 1]);

    foreach ([$empty, $ready] as $c) {
        $this->actingAs($admin)->put(route('admin.courses.update', $c), [
            'title' => $c->title, 'description' => 'd', 'track' => 'quran', 'is_published' => 1, 'completion_approved' => 1,
        ]);
    }

    expect($empty->fresh()->completion_approved_at)->toBeNull();
    expect($ready->fresh()->completion_approved_at)->not->toBeNull();
    expect($ready->fresh()->completion_approved_by)->toBe($admin->id);
    expect($ready->fresh()->is_published)->toBeTrue();
});
