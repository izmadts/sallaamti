<?php

use App\Models\QuranAdmission;
use App\Models\QuranLiveCourse;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Http;

// Owner (6 Dec 2026): fake Quran admissions (+923001234567, +1234567890,
// generated names). Placeholder numbers are refused, one account can send at
// most three admissions a day, and sign-up / admission carry reCAPTCHA v3.

function admissionPayload(array $o = []): array
{
    return array_merge([
        'guardian_name' => 'Abu Bakr', 'whatsapp_number' => '+923218876543', 'country' => 'Pakistan',
        'student_name' => 'Hamza ' . uniqid(), 'student_gender' => 'male', 'student_age' => 10,
        'teacher_preference' => 'no_preference', 'declaration_accepted' => true,
    ], $o);
}

function liveCourse(): QuranLiveCourse
{
    return QuranLiveCourse::forceCreate(['title' => 'Nazrah Live', 'created_by' => User::factory()->create()->id, 'is_published' => true]);
}

test('placeholder whatsapp numbers are refused', function () {
    $course = liveCourse();
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);

    foreach (['+923001234567', '+1234567890', '03333333333', '12345'] as $fake) {
        $this->actingAs($u, 'sanctum')->postJson(route('api.v1.quran-live.admissions.store', $course), admissionPayload(['whatsapp_number' => $fake]))
            ->assertStatus(422)->assertJsonValidationErrors('whatsapp_number');
    }
    $this->actingAs($u, 'sanctum')->postJson(route('api.v1.quran-live.admissions.store', $course), admissionPayload())->assertCreated();
});

test('one account can send at most three admissions a day', function () {
    $course = liveCourse();
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);

    for ($i = 0; $i < QuranAdmission::DAILY_LIMIT; $i++) {
        $this->actingAs($u, 'sanctum')->postJson(route('api.v1.quran-live.admissions.store', $course), admissionPayload())->assertCreated();
    }
    $this->actingAs($u, 'sanctum')->postJson(route('api.v1.quran-live.admissions.store', $course), admissionPayload())->assertStatus(429);
    expect(QuranAdmission::count())->toBe(QuranAdmission::DAILY_LIMIT);
});

test('sign-up is refused when reCAPTCHA says bot, and allowed when it says human', function () {
    $this->seed(\Database\Seeders\RoleSeeder::class);
    Setting::set('recaptcha_site_key', 'site', 'security');
    Setting::set('recaptcha_secret_key', 'secret', 'security');

    Http::fake(['www.google.com/recaptcha/*' => Http::sequence()
        ->push(['success' => true, 'score' => 0.1, 'action' => 'register'])
        ->push(['success' => true, 'score' => 0.9, 'action' => 'register'])]);
    $this->post(route('register'), ['name' => 'Bot', 'identifier' => 'bot@example.test', 'password' => 'Password123!', 'password_confirmation' => 'Password123!', 'recaptcha_token' => 't'])
        ->assertSessionHasErrors('identifier');
    expect(User::where('email', 'bot@example.test')->exists())->toBeFalse();

    $this->post(route('register'), ['name' => 'Real', 'identifier' => 'real@example.test', 'password' => 'Password123!', 'password_confirmation' => 'Password123!', 'recaptcha_token' => 't']);
    expect(User::where('email', 'real@example.test')->exists())->toBeTrue();
});
