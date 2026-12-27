<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// 13 Dec 2026: one member's picture was requested ~1,300 times a day,
// because other members got 403 for it (never cached) on every page view.

test('any logged-in member gets a profile picture, cacheable for a week', function () {
    Storage::fake('private');
    $path = UploadedFile::fake()->image('a.jpg')->store('avatars', 'private');
    $owner = User::factory()->create(['avatar' => $path, 'is_active' => true]);
    $viewer = User::factory()->create(['is_active' => true]);

    $this->actingAs($viewer);
    $url = $owner->avatarUrl();
    expect($url)->toContain('/user/avatar/' . $owner->id)->toContain('v=');

    $response = $this->get($url)->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('max-age=604800');
});

test('a visitor who is not logged in gets the initials picture, not a login redirect', function () {
    $owner = User::factory()->create(['avatar' => 'avatars/x.jpg']);

    expect($owner->avatarUrl())->toStartWith('https://ui-avatars.com/');
});

// Owner, 27 Dec 2026: a counselor's application selfie is only for our
// internal identity check; it is never their picture. Without an uploaded
// picture a counselor shows the Sallaamti "Nikah Counselor" badge.
test('a counselor without an avatar shows the counselor badge, never the application selfie', function () {
    $this->seed(\Database\Seeders\RoleSeeder::class);
    Storage::fake('private');
    $selfie = UploadedFile::fake()->image('selfie.jpg')->store('matchmaker-applications/selfies', 'private');
    $nc = User::factory()->create(['avatar' => null, 'is_active' => true]);
    $nc->assignRole('matchmaker');
    \App\Models\MatchmakerApplication::create([
        'user_id' => $nc->id, 'full_name' => 'NC Test', 'guardian_name' => 'G', 'mobile_number' => '03451234567', 'gender' => 'female',
        'age' => 30, 'marital_status' => 'married', 'qualification' => 'bachelors', 'selfie_photo' => $selfie,
        'status' => 'certified', 'level' => 'nikah_counselor',
    ]);

    expect($nc->apiAvatarPath())->toBeNull()
        ->and($nc->apiAvatarUrl())->toBe(asset(User::COUNSELOR_DEFAULT_AVATAR))
        ->and($nc->avatarUrl())->toBe(asset(User::COUNSELOR_DEFAULT_AVATAR))
        ->and(file_exists(public_path(User::COUNSELOR_DEFAULT_AVATAR)))->toBeTrue();

    $this->actingAs(User::factory()->create(['is_active' => true]), 'sanctum')
        ->get(route('api.v1.avatar', $nc))->assertNotFound();

    // A member who is not a counselor keeps the initials picture.
    expect(User::factory()->create(['avatar' => null])->apiAvatarUrl())->toStartWith('https://ui-avatars.com/');
});

test('a counselor sets their own picture from the app; it replaces the badge', function () {
    $this->seed(\Database\Seeders\RoleSeeder::class);
    Storage::fake('private');
    $nc = User::factory()->create(['avatar' => null, 'is_active' => true]);
    $nc->assignRole('matchmaker');

    $this->actingAs($nc, 'sanctum')->postJson('/api/v1/profile/avatar', [])->assertStatus(422)->assertJsonValidationErrors('avatar');

    $res = $this->actingAs($nc, 'sanctum')
        ->post('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('me.jpg', 600, 600)], ['Accept' => 'application/json'])
        ->assertOk();

    $nc->refresh();
    expect($nc->avatar)->not->toBeNull()
        ->and(Storage::disk('private')->exists($nc->avatar))->toBeTrue()
        ->and($res->json('user.avatar_url'))->toContain('/avatar/' . $nc->id);
});
