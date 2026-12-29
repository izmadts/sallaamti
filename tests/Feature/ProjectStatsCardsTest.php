<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Support\ProjectStats;
use Database\Seeders\RoleSeeder;

// Owner, 29 Dec 2026: number cards on every project's admin page.

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->admin->assignRole('admin');
});

test('course cards count joined, new and completed members per track', function () {
    $course = Course::create(['title' => 'Test Quran Course', 'slug' => 'test-quran-course', 'description' => 'x', 'track' => 'quran', 'is_published' => true, 'created_by' => $this->admin->id]);
    Course::create(['title' => 'Test Skill Course', 'slug' => 'test-skill-course', 'description' => 'x', 'track' => 'skills', 'is_published' => true, 'created_by' => $this->admin->id]);
    [$a, $b] = User::factory()->count(2)->create();
    Enrollment::create(['user_id' => $a->id, 'course_id' => $course->id, 'completed_at' => now()]);
    Enrollment::create(['user_id' => $b->id, 'course_id' => $course->id]);

    $cards = collect(ProjectStats::cards('quran'))->keyBy('label');

    expect($cards['Courses live']['value'])->toBe(1)
        ->and($cards['Members joined']['value'])->toBe(2)
        ->and($cards['Joined this week']['value'])->toBe(2)
        ->and($cards['Still learning']['value'])->toBe(1)
        ->and($cards['Completed']['value'])->toBe(1)
        ->and($cards['Completed']['hint'])->toBe('50% finish');
    expect(collect(ProjectStats::cards('skills'))->keyBy('label')['Members joined']['value'])->toBe(0);
});

test('every project page shows its cards', function (string $route, array $params, string $label) {
    $this->actingAs($this->admin)->get(route($route, $params))
        ->assertOk()
        ->assertSee($label);
})->with([
    'quran courses' => ['admin.courses.index', ['track' => 'quran'], 'Quran Learning'],
    'skills courses' => ['admin.courses.index', ['track' => 'skills'], 'Digital Skills'],
    'quran admissions' => ['admin.quran-admissions.index', [], 'Live class admissions'],
    'family' => ['admin.counseling-bookings.index', [], 'Sessions booked'],
    'challenges' => ['admin.challenges.index', [], 'Checked in today'],
    'library' => ['admin.library.index', [], 'Downloads'],
    'dashboard' => ['admin.dashboard', [], 'All projects at a glance'],
]);

test('an unknown project shows nothing', function () {
    expect(ProjectStats::cards('nope'))->toBe([]);
});
