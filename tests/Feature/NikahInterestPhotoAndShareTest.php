<?php

use App\Models\NikahInterest;
use App\Models\NikahProfile;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// Owner, 14 Dec 2026: the person you send interest to sees your full profile
// and your photo (if you allow photo sharing) while deciding, and can copy or
// share your details as text without your name, photo, contact or link.

function photoProfile(string $gender, array $attrs = []): NikahProfile
{
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'gender' => $gender]);
    $profile = NikahProfile::create(array_merge([
        'user_id' => $user->id, 'age' => 28, 'city' => 'Lahore', 'caste' => 'Rajput',
        'guardian_name' => 'Guardian '.$user->id, 'guardian_contact' => '0300'.str_pad((string) $user->id, 7, '0', STR_PAD_LEFT),
        'photo' => UploadedFile::fake()->image('p.jpg')->store('nikah/photos', 'private'),
        'allow_photo_sharing' => true, 'is_active' => true, 'visibility' => 'members_only',
    ], $attrs));
    $profile->forceFill(['verification_status' => 'verified', 'payment_status' => 'confirmed', 'public_token' => 'tok'.$user->id.str_repeat('x', 20)])->save();

    return $profile;
}

beforeEach(function () {
    Storage::fake('private');
    Setting::set('nikah_photo_on_interest_from', now()->subMinute()->toDateTimeString(), 'nikah');
});

test('the receiver of an interest sees the sender photo, not the other way round', function () {
    $a = photoProfile('male');
    $b = photoProfile('female');
    NikahInterest::create(['sender_profile_id' => $a->id, 'receiver_profile_id' => $b->id, 'status' => 'pending']);

    $this->actingAs($b->user, 'sanctum')->get("/api/v1/nikah/file/{$a->id}/photo")->assertOk();
    $this->actingAs($a->user, 'sanctum')->get("/api/v1/nikah/file/{$b->id}/photo")->assertForbidden();
});

test('no photo when the sender does not allow photo sharing', function () {
    $a = photoProfile('male', ['allow_photo_sharing' => false]);
    $b = photoProfile('female');
    NikahInterest::create(['sender_profile_id' => $a->id, 'receiver_profile_id' => $b->id, 'status' => 'pending']);

    $this->actingAs($b->user, 'sanctum')->get("/api/v1/nikah/file/{$a->id}/photo")->assertForbidden();
});

test('interests sent before the rule went live keep the old rule', function () {
    $a = photoProfile('male');
    $b = photoProfile('female');
    $old = NikahInterest::create(['sender_profile_id' => $a->id, 'receiver_profile_id' => $b->id, 'status' => 'pending']);
    $old->forceFill(['created_at' => now()->subDays(3)])->save();

    $this->actingAs($b->user, 'sanctum')->get("/api/v1/nikah/file/{$a->id}/photo")->assertForbidden();
});

test('the full profile shows every detail and a share text without contact or link', function () {
    $a = photoProfile('male', ['has_children' => false, 'living_situation' => 'with_mother']);
    $b = photoProfile('female');
    NikahInterest::create(['sender_profile_id' => $a->id, 'receiver_profile_id' => $b->id, 'status' => 'pending']);

    $res = $this->actingAs($b->user, 'sanctum')->getJson("/api/v1/nikah/profile/{$a->id}")
        ->assertOk()
        ->assertJsonPath('profile.caste', 'Rajput')
        ->assertJsonPath('profile.living_situation', 'with_mother')
        ->assertJsonPath('contact', null);

    $share = $res->json('share_text');
    expect($share)->toContain('Profile #'.$a->id)
        ->not->toContain($a->guardian_contact)
        ->not->toContain($a->guardian_name)
        ->not->toContain($a->public_token);
});

test('a member gets their own share text with their personal link', function () {
    $a = photoProfile('male');

    $res = $this->actingAs($a->user, 'sanctum')->getJson('/api/v1/nikah/profile')->assertOk();

    expect(json_encode($res->json()))->toContain($a->public_token);
});

test('a hidden or private sender still opens for the person they sent interest to', function () {
    $a = photoProfile('male', ['visibility' => 'private', 'is_active' => false]);
    $b = photoProfile('female');
    $c = photoProfile('female');
    $interest = NikahInterest::create(['sender_profile_id' => $a->id, 'receiver_profile_id' => $b->id, 'status' => 'pending']);

    $this->actingAs($b->user, 'sanctum')->getJson("/api/v1/nikah/profile/{$a->id}")
        ->assertOk()
        ->assertJsonPath('interest_status', 'pending')
        ->assertJsonPath('is_mine_sent', false);

    // Anyone else still gets a 404, now with a message the app can show.
    $res = $this->actingAs($c->user, 'sanctum')->getJson("/api/v1/nikah/profile/{$a->id}")->assertNotFound();
    expect($res->json('message'))->not->toBeEmpty();

    // Once B declines, the private profile closes again.
    $interest->update(['status' => 'declined']);
    $this->actingAs($b->user, 'sanctum')->getJson("/api/v1/nikah/profile/{$a->id}")->assertNotFound();
});

test('a suspended sender stays closed even with a pending interest', function () {
    $a = photoProfile('male');
    $a->forceFill(['suspended_at' => now()])->save();
    $b = photoProfile('female');
    NikahInterest::create(['sender_profile_id' => $a->id, 'receiver_profile_id' => $b->id, 'status' => 'pending']);

    $this->actingAs($b->user, 'sanctum')->getJson("/api/v1/nikah/profile/{$a->id}")->assertNotFound();
});
