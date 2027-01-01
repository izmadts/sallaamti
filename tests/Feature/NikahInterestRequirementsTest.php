<?php

use App\Http\Middleware\RequireMinAppBuild;
use App\Models\NikahInterest;
use App\Models\NikahInterestReport;
use App\Models\NikahProfile;
use App\Models\Setting;
use App\Models\User;
use App\Support\NikahRequirements;
use Illuminate\Support\Carbon;

// Owner, 1 Jan 2027: interest only from members who meet the receiver's
// requirements (marital status, age range, minimum education; "Any" or empty
// rules nobody out), 5 a day, reports pause repeat senders.

function reqProfile(string $gender, array $attrs = []): NikahProfile
{
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'gender' => $gender]);
    $profile = NikahProfile::create(array_merge([
        'user_id' => $user->id, 'age' => 28, 'city' => 'Lahore', 'marital_status' => 'never_married',
        'education' => "Bachelor's",
        'guardian_name' => 'Guardian '.$user->id, 'guardian_contact' => '0300999'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT),
        'is_active' => true, 'visibility' => 'members_only',
    ], $attrs));
    $profile->forceFill(['verification_status' => 'verified', 'payment_status' => 'confirmed'])->save();

    return $profile->fresh();
}

function picky(array $attrs = []): NikahProfile
{
    return reqProfile('female', array_merge([
        'pref_marital_status' => 'never_married', 'pref_min_age' => 25, 'pref_max_age' => 32, 'pref_education' => "Bachelor's",
    ], $attrs));
}

test('a sender who meets none of the requirements gets 409 with all three', function () {
    $her = picky();
    $him = reqProfile('male', ['marital_status' => 'married', 'age' => 45, 'education' => 'Matric / O-Levels']);

    $this->actingAs($him->user, 'sanctum')->postJson("/api/v1/nikah/interests/{$her->id}")
        ->assertStatus(409)
        ->assertJsonPath('code', 'requirements_not_met')
        ->assertJsonPath('failed', ['marital_status', 'age', 'education']);

    expect(NikahInterest::count())->toBe(0);
});

test('minimum education is "at least": a Master\'s meets a Bachelor\'s requirement', function () {
    $her = picky();
    $him = reqProfile('male', ['age' => 30, 'education' => "Master's"]);

    $this->actingAs($him->user, 'sanctum')->postJson("/api/v1/nikah/interests/{$her->id}")->assertSuccessful();
    expect(NikahInterest::count())->toBe(1);
});

test('Any or empty requirements never rule anyone out', function () {
    $him = reqProfile('male', ['marital_status' => 'divorced', 'age' => 50, 'education' => 'Other']);
    $any = reqProfile('female', ['pref_marital_status' => 'Any', 'pref_education' => 'Any']);
    $empty = reqProfile('female', ['pref_marital_status' => null, 'pref_education' => null, 'pref_min_age' => null, 'pref_max_age' => null]);

    $this->actingAs($him->user, 'sanctum')->postJson("/api/v1/nikah/interests/{$any->id}")->assertSuccessful();
    $this->actingAs($him->user, 'sanctum')->postJson("/api/v1/nikah/interests/{$empty->id}")->assertSuccessful();
});

test('unknown sender data is not held against them, khula counts as divorced', function () {
    $her = picky(['pref_marital_status' => 'divorced']);
    $him = reqProfile('male', ['marital_status' => 'khula', 'age' => 30, 'education' => 'some old free text']);

    expect(NikahRequirements::failsFor($him, $her))->toBe([]);
});

test('if she already sent him interest, he can reply whatever her requirements say', function () {
    $her = picky();
    $him = reqProfile('male', ['marital_status' => 'married', 'age' => 45]);
    NikahInterest::create(['sender_profile_id' => $her->id, 'receiver_profile_id' => $him->id, 'status' => 'pending']);

    expect(NikahRequirements::blockingFor($him, $her))->toBe([]);
});

test('the 6th interest in a day gets 429, the next day it goes', function () {
    Carbon::setTestNow('2027-01-05 10:00:00');
    $him = reqProfile('male');
    $girls = collect(range(1, 6))->map(fn () => reqProfile('female'));

    foreach ($girls->take(5) as $g) {
        $this->actingAs($him->user, 'sanctum')->postJson("/api/v1/nikah/interests/{$g->id}")->assertSuccessful();
    }
    $this->actingAs($him->user, 'sanctum')->postJson("/api/v1/nikah/interests/{$girls[5]->id}")
        ->assertStatus(429)->assertJsonPath('code', 'daily_limit');

    Carbon::setTestNow('2027-01-06 10:00:00');
    \Illuminate\Support\Facades\RateLimiter::clear('nikah-interest-send:'.$him->user->id);
    $this->actingAs($him->user, 'sanctum')->postJson("/api/v1/nikah/interests/{$girls[5]->id}")->assertSuccessful();
    Carbon::setTestNow();
});

test('the admin can change the daily limit', function () {
    Setting::set('nikah_interest_daily_limit', 1, 'payment');
    $him = reqProfile('male');
    $a = reqProfile('female');
    $b = reqProfile('female');

    $this->actingAs($him->user, 'sanctum')->postJson("/api/v1/nikah/interests/{$a->id}")->assertSuccessful();
    $this->actingAs($him->user, 'sanctum')->postJson("/api/v1/nikah/interests/{$b->id}")->assertStatus(429);
});

test('browse hides profiles whose requirements the viewer does not meet', function () {
    $him = reqProfile('male', ['marital_status' => 'married', 'age' => 45]);
    $picky = picky();
    $open = reqProfile('female', ['pref_marital_status' => 'Any']);

    $ids = collect($this->actingAs($him->user, 'sanctum')->getJson('/api/v1/nikah/browse')->assertOk()->json('profiles'))->pluck('id');

    expect($ids)->toContain($open->id)->not->toContain($picky->id);
});

test('profile detail tells build 81 it cannot send; older builds get no new fields', function () {
    $her = picky();
    $him = reqProfile('male', ['age' => 45]);

    $this->actingAs($him->user, 'sanctum')->withHeader('X-App-Build', '81')->getJson("/api/v1/nikah/profile/{$her->id}")
        ->assertOk()->assertJsonPath('can_send_interest', false)->assertJsonPath('requirements_failed', ['age']);

    $old = $this->actingAs($him->user, 'sanctum')->withHeader('X-App-Build', '80')->getJson("/api/v1/nikah/profile/{$her->id}")->assertOk();
    expect($old->json())->not->toHaveKey('can_send_interest');
});

test('the inbox marks which received interests meet my requirements (build 81)', function () {
    $her = picky();
    $good = reqProfile('male', ['age' => 30]);
    $bad = reqProfile('male', ['age' => 45]);
    NikahInterest::create(['sender_profile_id' => $good->id, 'receiver_profile_id' => $her->id, 'status' => 'pending']);
    NikahInterest::create(['sender_profile_id' => $bad->id, 'receiver_profile_id' => $her->id, 'status' => 'pending']);

    $res = $this->actingAs($her->user, 'sanctum')->withHeader('X-App-Build', '81')->getJson('/api/v1/nikah/interests')->assertOk();
    $rows = collect($res->json('received'))->keyBy('profile.id');

    expect($rows[$good->id]['meets_requirements'])->toBeTrue()
        ->and($rows[$bad->id]['meets_requirements'])->toBeFalse()
        ->and($rows[$bad->id]['requirements_failed'])->toBe(['age']);

    $old = $this->actingAs($her->user, 'sanctum')->withHeader('X-App-Build', '80')->getJson('/api/v1/nikah/interests')->assertOk();
    expect($old->json('received.0'))->not->toHaveKey('meets_requirements');
});

test('a report declines the interest; 3 reports warn, 5 pause sending for 7 days', function () {
    $him = reqProfile('male');
    $girls = collect(range(1, 5))->map(fn () => reqProfile('female'));

    foreach ($girls as $i => $g) {
        $interest = NikahInterest::create(['sender_profile_id' => $him->id, 'receiver_profile_id' => $g->id, 'status' => 'pending']);
        $this->actingAs($g->user, 'sanctum')->postJson("/api/v1/nikah/interests/{$interest->id}/report")
            ->assertOk()->assertJsonPath('status', 'declined');
        if ($i === 2) {
            expect($him->user->notifications()->where('type', \App\Notifications\NikahInterestReportNotice::class)->count())->toBe(1);
            expect($him->fresh()->interest_blocked_until)->toBeNull();
        }
    }

    expect($him->fresh()->interest_blocked_until?->isFuture())->toBeTrue();

    $new = reqProfile('female');
    $this->actingAs($him->user, 'sanctum')->postJson("/api/v1/nikah/interests/{$new->id}")
        ->assertStatus(403)->assertJsonPath('code', 'interest_blocked');

    // The admin lifts it early.
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $admin->assignRole('admin');
    $this->actingAs($admin, 'web')->get(route('admin.nikah.interest-reports'))->assertOk()->assertSee('Paused until');
    $this->actingAs($admin, 'web')->post(route('admin.nikah.interest-reports.unblock', $him))->assertRedirect();
    expect($him->fresh()->interest_blocked_until)->toBeNull();
});

test('only the receiver can report, and only once', function () {
    $her = reqProfile('female');
    $him = reqProfile('male');
    $other = reqProfile('female');
    $interest = NikahInterest::create(['sender_profile_id' => $him->id, 'receiver_profile_id' => $her->id, 'status' => 'pending']);

    $this->actingAs($other->user, 'sanctum')->postJson("/api/v1/nikah/interests/{$interest->id}/report")->assertForbidden();
    $this->actingAs($her->user, 'sanctum')->postJson("/api/v1/nikah/interests/{$interest->id}/report")->assertOk();
    $this->actingAs($her->user, 'sanctum')->postJson("/api/v1/nikah/interests/{$interest->id}/report")->assertOk();

    expect(NikahInterestReport::count())->toBe(1);
});

test('web: interests page has the two tabs and the report button; report works', function () {
    $her = picky();
    $bad = reqProfile('male', ['age' => 45]);
    $interest = NikahInterest::create(['sender_profile_id' => $bad->id, 'receiver_profile_id' => $her->id, 'status' => 'pending']);

    $this->actingAs($her->user)->get(route('nikah.interests'))->assertOk()
        ->assertSee('Meet my requirements')->assertSee('Requirements not met');

    $this->actingAs($her->user)->post(route('nikah.interest.report', $interest))->assertRedirect();
    expect($interest->fresh()->status)->toBe('declined');
});

test('web: profile page shows the requirements box instead of Express Interest', function () {
    $her = picky();
    $him = reqProfile('male', ['age' => 45]);

    $this->actingAs($him->user)->get(route('nikah.profile.view', $her))->assertOk()
        ->assertSee("You don't meet this profile's requirements");
});

test('web wizard and app build 81 need minimum education (Any is fine); older builds do not', function () {
    $me = reqProfile('male', ['pref_education' => null]);

    $missing = NikahRequirements::missing($me);
    expect($missing)->toContain('education');

    $this->actingAs($me->user, 'sanctum')->withHeader('X-App-Build', '81')->getJson('/api/v1/nikah/profile')
        ->assertOk()->assertJsonPath('requirements_missing', true);
    $old = $this->actingAs($me->user, 'sanctum')->withHeader('X-App-Build', '80')->getJson('/api/v1/nikah/profile')->assertOk();
    expect($old->json())->not->toHaveKey('requirements_missing');

    $me->update(['pref_education' => 'Any', 'pref_marital_status' => 'Any', 'pref_min_age' => 20, 'pref_max_age' => 40]);
    expect(NikahRequirements::missing($me->fresh()))->toBe([]);
});

test('app-version gives the update notes in both languages', function () {
    $this->getJson('/api/v1/meta/app-version?app=member')->assertOk()
        ->assertJsonCount(3, 'notes_ur')->assertJsonCount(3, 'notes_en');

    Setting::set('member_app_update_notes_en', "One\nTwo", 'app');
    $this->getJson('/api/v1/meta/app-version?app=member')->assertJsonPath('notes_en', ['One', 'Two']);
});

test('a build below the minimum gets 426 with Urdu and English; meta and unknown apps pass', function () {
    Setting::set('member_app_min_build', 81, 'app');
    $me = reqProfile('male');

    $res = $this->actingAs($me->user, 'sanctum')->withHeaders(['X-App-Build' => '80', 'User-Agent' => 'SallaamtiApp/80 (Android)'])
        ->getJson('/api/v1/nikah/profile')->assertStatus(426)->assertJsonPath('code', 'update_required');
    expect($res->json('message'))->toContain('Please update')->toContain('ایپ');

    $this->withHeaders(['X-App-Build' => '80', 'User-Agent' => 'SallaamtiApp/80 (Android)'])->getJson('/api/v1/meta/app-version?app=member')->assertOk();
    $this->actingAs($me->user, 'sanctum')->withHeaders(['X-App-Build' => '81', 'User-Agent' => 'SallaamtiApp/81 (Android)'])->getJson('/api/v1/nikah/profile')->assertOk();

    // The NC app has its own minimum (not set): not blocked.
    $this->withHeaders(['X-App-Build' => '20', 'User-Agent' => 'SallaamtiNikahCounselor/20 (Android)'])->getJson('/api/v1/meta/app-version?app=matchmaker')->assertOk();
    expect(class_exists(RequireMinAppBuild::class))->toBeTrue();
});

test('free-text education from old profiles is read smartly; anything unclear rules nobody out', function () {
    // Her requirement typed as free text: "minimum bachelor".
    $her = reqProfile('female', ['pref_education' => 'minimum bachelor', 'pref_marital_status' => 'Any']);

    expect(NikahRequirements::educationFails('F.A', $her->pref_education))->toBeTrue()
        ->and(NikahRequirements::educationFails('M.A english', $her->pref_education))->toBeFalse()
        ->and(NikahRequirements::educationFails('Bs botany', $her->pref_education))->toBeFalse()
        ->and(NikahRequirements::educationFails('Under matric', 'Matric / O-Levels'))->toBeTrue()
        ->and(NikahRequirements::educationFails('well educated', $her->pref_education))->toBeFalse()
        ->and(NikahRequirements::educationFails('Middle', 'koi bhi'))->toBeFalse()
        ->and(NikahRequirements::educationFails('Middle', 'Hafiza'))->toBeFalse()
        ->and(NikahRequirements::educationFails('matric', 'Matric or inter'))->toBeFalse();
});
