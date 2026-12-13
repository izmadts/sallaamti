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
