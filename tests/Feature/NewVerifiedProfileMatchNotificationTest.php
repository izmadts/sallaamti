<?php

use App\Models\NikahBlock;
use App\Models\NikahProfile;
use App\Models\User;
use App\Notifications\NikahNewMatchingProfile;
use Database\Seeders\RoleSeeder;

// Owner, 22 Dec 2026: the moment a profile is verified, members of the
// opposite gender in that city (or who prefer that city), verified or still
// pending, whose preferences fit both ways, are told about it.

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function matchProfile(string $gender, string $city, array $profile = [], array $state = []): NikahProfile
{
    $user = User::factory()->create(['gender' => $gender, 'city' => $city, 'is_active' => true, 'email_verified_at' => now()]);
    $p = NikahProfile::create(array_merge([
        'user_id' => $user->id, 'age' => 28, 'city' => $city, 'marital_status' => 'never_married',
        'guardian_name' => 'Father', 'guardian_contact' => '03001234567',
    ], $profile));
    $p->forceFill(array_merge(['verification_status' => 'pending', 'payment_status' => 'unpaid', 'visibility' => 'public', 'is_active' => true], $state))->save();

    return $p->fresh();
}

function verify(NikahProfile $p): void
{
    $p->forceFill(['verification_status' => 'verified', 'payment_status' => 'confirmed'])->save();
}

function toldAbout(NikahProfile $recipient, NikahProfile $new): bool
{
    return $recipient->user->notifications()
        ->where('type', NikahNewMatchingProfile::class)
        ->get()
        ->contains(fn ($n) => (int) ($n->data['profile_id'] ?? 0) === $new->id);
}

it('tells the right members, verified or pending, and nobody else', function () {
    $sameCityPending = matchProfile('female', 'Lahore', ['pref_min_age' => 25, 'pref_max_age' => 32]);
    $sameCityVerified = matchProfile('female', 'lahore ', [], ['verification_status' => 'verified', 'payment_status' => 'confirmed']);
    $prefersLahore = matchProfile('female', 'Karachi', ['pref_city' => 'Lahore']);
    $otherCity = matchProfile('female', 'Karachi');
    $sameGender = matchProfile('male', 'Lahore');
    $tooOldForHer = matchProfile('female', 'Lahore', ['pref_min_age' => 22, 'pref_max_age' => 26]);
    $sheIsTooOldForHim = matchProfile('female', 'Lahore', ['age' => 40]);
    $wrongSect = matchProfile('female', 'Lahore', ['pref_sect' => 'Shia']);
    $rejected = matchProfile('female', 'Lahore', [], ['verification_status' => 'rejected']);
    $blocked = matchProfile('female', 'Lahore');

    $new = matchProfile('male', 'Lahore', ['age' => 29, 'sect' => 'Sunni', 'pref_min_age' => 20, 'pref_max_age' => 35]);
    NikahBlock::create(['blocker_profile_id' => $blocked->id, 'blocked_profile_id' => $new->id]);

    verify($new);

    expect(toldAbout($sameCityPending, $new))->toBeTrue()
        ->and(toldAbout($sameCityVerified, $new))->toBeTrue()
        ->and(toldAbout($prefersLahore, $new))->toBeTrue()
        ->and(toldAbout($otherCity, $new))->toBeFalse()
        ->and(toldAbout($sameGender, $new))->toBeFalse()
        ->and(toldAbout($tooOldForHer, $new))->toBeFalse()
        ->and(toldAbout($sheIsTooOldForHim, $new))->toBeFalse()
        ->and(toldAbout($wrongSect, $new))->toBeFalse()
        ->and(toldAbout($rejected, $new))->toBeFalse()
        ->and(toldAbout($blocked, $new))->toBeFalse();
});

it('asks what fits the recipient: open the profile, pay, or wait for review', function () {
    $verified = matchProfile('female', 'Multan', [], ['verification_status' => 'verified', 'payment_status' => 'confirmed']);
    $unpaid = matchProfile('female', 'Multan');
    $paidWaiting = matchProfile('female', 'Multan', [], ['payment_status' => 'confirmed']);
    $unpaid->user->forceFill(['app_locale' => 'ur'])->save();
    $verified->user->forceFill(['app_locale' => 'en'])->save();

    $new = matchProfile('male', 'Multan');
    verify($new);

    $row = fn (NikahProfile $p) => $p->user->notifications()->where('type', NikahNewMatchingProfile::class)->first()->data;

    expect($row($verified)['state'])->toBe('can_view')
        ->and($row($verified)['url'])->toBe(route('nikah.profile.view', $new->id))
        ->and($row($verified)['message'])->toContain('Profile #' . $new->id)
        ->and($row($verified)['message'])->not->toContain($new->user->name)
        ->and($row($unpaid)['state'])->toBe('needs_payment')
        ->and($row($unpaid)['url'])->toBe(route('nikah.payment'))
        ->and($row($unpaid)['message'])->toContain('تصدیق')
        ->and($row($paidWaiting)['state'])->toBe('awaiting_review');
});

it('announces a profile once only, even if verified again', function () {
    $her = matchProfile('female', 'Quetta');
    $new = matchProfile('male', 'Quetta');

    verify($new);
    $new->forceFill(['verification_status' => 'rejected'])->save();
    verify($new);

    expect($her->user->notifications()->where('type', NikahNewMatchingProfile::class)->count())->toBe(1)
        ->and($new->fresh()->new_match_notified_at)->not->toBeNull();
});

it('sends a member at most three of these a day', function () {
    $her = matchProfile('female', 'Sialkot');
    foreach (range(1, 4) as $i) {
        verify(matchProfile('male', 'Sialkot'));
    }

    expect($her->user->notifications()->where('type', NikahNewMatchingProfile::class)->count())->toBe(3);
});

it('is sent when admin approves a profile', function () {
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->assignRole('admin');
    $her = matchProfile('female', 'Peshawar');
    $new = matchProfile('male', 'Peshawar', [], ['payment_status' => 'confirmed']);

    $this->actingAs($admin)->post(route('admin.nikah.approve', $new))->assertRedirect();

    expect($new->fresh()->verification_status)->toBe('verified')
        ->and(toldAbout($her, $new))->toBeTrue();
});
