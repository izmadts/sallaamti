<?php

use App\Models\Comment;
use App\Models\DuaRequest;
use App\Models\User;
use App\Notifications\CommentReceived;
use App\Notifications\ReactionReceived;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Cache;

// Owner (22 Dec 2026): every notification, in the app list and as a system
// push, must open exactly the item it is about. These pin the ids the apps
// route on.

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    Cache::flush();
});

function landingMember(): User
{
    return User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
}

test('one wall item can be fetched on its own, only when approved', function () {
    $author = landingMember();
    $dua = DuaRequest::create(['user_id' => $author->id, 'kind' => 'general', 'body' => 'Please make dua', 'status' => 'approved']);
    $pending = DuaRequest::create(['user_id' => $author->id, 'kind' => 'general', 'body' => 'Not yet', 'status' => 'pending']);

    $this->actingAs(landingMember(), 'sanctum')->getJson("/api/v1/wall/dua/{$dua->id}")
        ->assertOk()
        ->assertJsonPath('item.id', $dua->id)
        ->assertJsonPath('item.type', 'dua')
        ->assertJsonPath('item.body', 'Please make dua');

    $this->actingAs(landingMember(), 'sanctum')->getJson("/api/v1/wall/dua/{$pending->id}")->assertNotFound();
});

test('comment and reaction notifications carry the exact wall item', function () {
    $author = landingMember();
    $other = landingMember();
    $dua = DuaRequest::create(['user_id' => $author->id, 'kind' => 'general', 'body' => 'x', 'status' => 'approved']);
    $comment = Comment::create(['commentable_type' => DuaRequest::class, 'commentable_id' => $dua->id, 'user_id' => $other->id, 'body' => 'Ameen']);

    $n = new CommentReceived($comment, $other);
    expect($n->toFcm($author)['data'])->toMatchArray(['type' => 'wall_comment', 'wall_type' => 'dua', 'wall_id' => (string) $dua->id])
        ->and($n->toArray($author))->toMatchArray(['wall_type' => 'dua', 'wall_id' => $dua->id, 'url' => route('wall.dua.show', $dua)]);

    $r = new ReactionReceived($dua, $other, 'like');
    expect($r->toFcm($author)['data'])->toMatchArray(['type' => 'wall_reaction', 'wall_type' => 'dua', 'wall_id' => (string) $dua->id])
        ->and($r->toArray($author)['url'])->toBe(route('wall.dua.show', $dua));
});
