<?php

use App\Models\Course;
use App\Models\CourseFeePayment;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Quiz;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

// Owner, 25 Dec 2026: "Certificate fee rakho, sirf Digital courses ke liye".
// Pay first, the admin confirms, then the final test and the certificate.

function feeCourse(string $track, ?int $fee = null): array
{
    $course = Course::create(['title' => 'C '.uniqid(), 'slug' => 'c-'.uniqid(), 'track' => $track, 'certificate_fee' => $fee, 'is_published' => true, 'created_by' => User::factory()->create()->id]);
    $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'L1', 'content' => 'x', 'order' => 1]);
    $course->forceFill(['completion_approved_at' => now()])->save();
    Quiz::create(['course_id' => $course->id, 'title' => 'Final', 'passing_percentage' => 50]);
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    Enrollment::create(['user_id' => $u->id, 'course_id' => $course->id]);
    LessonProgress::create(['user_id' => $u->id, 'lesson_id' => $lesson->id, 'completed_at' => now()]);

    return [$course->fresh(), $u];
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Notification::fake();
    Storage::fake('private');
});

test('quran courses never ask for the fee', function () {
    [$course, $u] = feeCourse('quran');
    expect($course->certificateFee())->toBe(0);
    expect($course->isCertificateFeeClearedFor($u))->toBeTrue();
    $this->actingAs($u, 'sanctum')->getJson("/api/v1/learning/courses/{$course->id}")
        ->assertOk()->assertJsonPath('final_quiz_unlocked', true)->assertJsonPath('certificate_fee.required', false);
});

test('a digital skills course locks the final test until the fee is confirmed', function () {
    [$course, $u] = feeCourse('skills', 4000);

    $this->actingAs($u, 'sanctum')->getJson("/api/v1/learning/courses/{$course->id}")
        ->assertOk()
        ->assertJsonPath('final_quiz_unlocked', false)
        ->assertJsonPath('certificate_fee.amount', 4000)
        ->assertJsonPath('certificate_fee.status', 'unpaid');
    $this->actingAs($u, 'sanctum')->getJson("/api/v1/learning/courses/{$course->id}/quiz")
        ->assertStatus(402)->assertJsonPath('code', 'certificate_fee_required');
    $this->actingAs($u)->get(route('quiz.show', $course))->assertRedirect(route('courses.certificate-fee', $course));

    // pay through the app
    $this->actingAs($u, 'sanctum')->post("/api/v1/learning/courses/{$course->id}/certificate-fee", [
        'payment_method' => 'jazzcash', 'payment_reference' => 'T123',
        'payment_screenshot' => UploadedFile::fake()->image('r.jpg'),
    ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('certificate_fee.status', 'submitted');

    $payment = CourseFeePayment::first();
    expect($payment->amount)->toBe(4000);
    // still locked while waiting
    $this->actingAs($u, 'sanctum')->getJson("/api/v1/learning/courses/{$course->id}/quiz")->assertStatus(402);

    // admin confirms
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->assignRole('admin');
    $this->actingAs($admin)->post(route('admin.course-fees.confirm', $payment))->assertRedirect();
    expect($payment->fresh()->status)->toBe('confirmed');

    $this->actingAs($u, 'sanctum')->getJson("/api/v1/learning/courses/{$course->id}")
        ->assertJsonPath('final_quiz_unlocked', true)->assertJsonPath('certificate_fee.status', 'confirmed');
    $this->actingAs($u, 'sanctum')->getJson("/api/v1/learning/courses/{$course->id}/quiz")->assertOk();
});

test('the default fee applies when the course has none set, and a rejected proof can be sent again', function () {
    [$course, $u] = feeCourse('skills');
    expect($course->certificateFee())->toBe(Course::DEFAULT_CERTIFICATE_FEE);

    $this->actingAs($u)->post(route('courses.certificate-fee.store', $course), [
        'payment_method' => 'bank_transfer', 'payment_screenshot' => UploadedFile::fake()->image('r.jpg'),
    ])->assertRedirect(route('courses.certificate-fee', $course));

    $payment = CourseFeePayment::first();
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->assignRole('admin');
    $this->actingAs($admin)->post(route('admin.course-fees.reject', $payment), ['rejection_reason' => 'Amount missing'])->assertRedirect();
    expect($payment->fresh()->status)->toBe('rejected');

    $this->actingAs($u)->get(route('courses.certificate-fee', $course))->assertOk()->assertSee('Amount missing');
    $this->actingAs($u)->post(route('courses.certificate-fee.store', $course), [
        'payment_method' => 'easypaisa', 'payment_screenshot' => UploadedFile::fake()->image('r2.jpg'),
    ])->assertRedirect();
    expect($payment->fresh()->status)->toBe('submitted');
    expect(CourseFeePayment::count())->toBe(1);
});

test('a free digital course (fee 0) works like before', function () {
    [$course, $u] = feeCourse('skills', 0);
    expect($course->isCertificateFeeClearedFor($u))->toBeTrue();
    $this->actingAs($u, 'sanctum')->getJson("/api/v1/learning/courses/{$course->id}/quiz")->assertOk();
});

test('a student who got the certificate before the fee came in is not asked for it', function () {
    [$course, $u] = feeCourse('skills', 4000);
    \App\Models\Certificate::create(['certificate_number' => 'SC-TEST-1', 'user_id' => $u->id, 'course_id' => $course->id, 'title' => 'Done', 'status' => 'approved', 'issued_at' => now()]);

    expect($course->certificateFeeStatusFor($u))->toBe('not_required');
    $this->actingAs($u, 'sanctum')->getJson("/api/v1/learning/courses/{$course->id}")
        ->assertOk()->assertJsonPath('certificate_fee.status', 'not_required')->assertJsonPath('final_quiz_unlocked', true);
});
