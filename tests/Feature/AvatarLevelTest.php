<?php

use App\Models\DuaRequest;
use App\Models\User;
use App\Services\MemberJourney;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

// Owner (9 Dec 2026): every member's picture shows their level, everywhere.

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    Notification::fake();
    Cache::flush();
});

function levelMember(array $a = []): User
{
    return User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'gender' => 'male'] + $a);
}

test('the Wall sends each member author\'s level with their picture', function () {
    $author = levelMember(['journey_level' => 7]);
    DuaRequest::create(['user_id' => $author->id, 'kind' => 'general', 'body' => 'Level post', 'status' => 'approved']);

    $this->actingAs(levelMember(), 'sanctum')->getJson('/api/v1/wall')->assertOk()
        ->assertJsonPath('items.0.author.level', 7);
});

test('a member who hides achievements shows no level to others, but sees their own', function () {
    $author = levelMember(['journey_level' => 7, 'show_achievements' => false]);
    DuaRequest::create(['user_id' => $author->id, 'kind' => 'general', 'body' => 'Hidden level', 'status' => 'approved']);

    $this->actingAs(levelMember(), 'sanctum')->getJson('/api/v1/wall')->assertJsonPath('items.0.author.level', null);
    $this->actingAs($author, 'sanctum')->getJson('/api/v1/wall')->assertJsonPath('items.0.author.level', 7);
});

test('a member with no saved level shows level 1', function () {
    expect(MemberJourney::shownLevel(levelMember()))->toBe(1);
});

test('the saved level rises with the journey and never goes down', function () {
    $user = levelMember();
    MemberJourney::rememberLevel($user, 4);
    expect($user->fresh()->journey_level)->toBe(4);

    MemberJourney::rememberLevel($user->fresh(), 2);
    expect($user->fresh()->journey_level)->toBe(4);
});

test('journey:sync-levels fills the level without posting milestones', function () {
    $user = levelMember(['announced_level' => 1]);

    $this->artisan('journey:sync-levels')->assertSuccessful();

    expect($user->fresh()->journey_level)->toBeGreaterThanOrEqual(1)
        ->and(DuaRequest::where('kind', 'milestone')->count())->toBe(0);
});
