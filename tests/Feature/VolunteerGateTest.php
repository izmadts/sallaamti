<?php

use App\Models\Challenge;
use App\Models\Course;
use App\Models\User;
use App\Models\VolunteerApplication;
use App\Services\VolunteerGate;
use Database\Seeders\PanchWaqtNamazChallengeSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\DB;

// Volunteer conditions (levels plan, owner 5-6 Dec 2026): Level 5, the 5
// daily prayers challenge, and the Tawheed + Do's & Don'ts courses.

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    $this->seed(PanchWaqtNamazChallengeSeeder::class);
    $owner = User::factory()->create();
    foreach (VolunteerGate::DEFAULT_COURSES as $slug) {
        Course::create(['title' => "دورہ $slug · Course $slug", 'slug' => $slug, 'is_published' => true, 'created_by' => $owner->id]);
    }
});

test('a new member sees the checklist and cannot apply', function () {
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $gate = VolunteerGate::check($u);
    expect($gate['ok'])->toBeFalse()->and($gate['total'])->toBe(4)->and($gate['done'])->toBe(0)
        ->and(collect($gate['items'])->pluck('key')->all())->toBe(['level', 'prayer', 'course_tawheed-quran-ki-roshni-mein', 'course_quran-ke-ahkam-kya-karein-kya-na-karein']);

    $this->actingAs($u, 'sanctum')->getJson('/api/v1/volunteer/status')->assertOk()->assertJsonPath('requirements.ok', false);
    $this->actingAs($u, 'sanctum')->postJson('/api/v1/volunteer/apply', ['city' => 'Lahore'])->assertStatus(422);
    $this->actingAs($u)->get('/volunteer')->assertOk()->assertDontSee('name="area_of_interest"', false);
    expect(VolunteerApplication::count())->toBe(0);
});

test('with every condition met the member can apply', function () {
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'phone' => '03001112233', 'created_at' => now()->subDays(1000)]); // membership stars: Level 5+
    $c = Challenge::where('slug', VolunteerGate::PRAYER_CHALLENGE)->first();
    DB::table('challenge_participants')->insert(['challenge_id' => $c->id, 'user_id' => $u->id, 'days_done' => 40, 'joined_at' => now(), 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    foreach (Course::all() as $course) {
        DB::table('enrollments')->insert(['user_id' => $u->id, 'course_id' => $course->id, 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    expect(VolunteerGate::check($u)['ok'])->toBeTrue();
    $this->actingAs($u, 'sanctum')->postJson('/api/v1/volunteer/apply', ['city' => 'Lahore'])->assertCreated();
});

test('members who applied before are not affected', function () {
    $u = User::factory()->create(['is_active' => true]);
    VolunteerApplication::create(['user_id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => '03001234567', 'status' => 'approved']);
    expect(VolunteerGate::check($u))->toMatchArray(['ok' => true, 'exempt' => true]);
});

test('admin chooses the required courses', function () {
    \App\Models\Setting::set(VolunteerGate::SETTING, 'tawheed-quran-ki-roshni-mein', 'general');
    $u = User::factory()->create(['is_active' => true]);
    expect(VolunteerGate::check($u)['total'])->toBe(3);
});
