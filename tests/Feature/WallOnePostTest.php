<?php

use App\Models\DuaRequest;
use App\Models\Reaction;
use App\Models\User;
use App\Notifications\ReactionReceived;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

// Owner, 26 Dec 2026: one kind of Wall post (no separate dua), photo-only posts allowed.

function wallMember(): User
{
    return User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
}

it('saves every web post as general, even when kind dua is sent', function () {
    $u = wallMember();
    $this->actingAs($u)->post(route('wall.store'), ['body' => 'hello', 'kind' => 'dua'])->assertRedirect();
    expect(DuaRequest::where('user_id', $u->id)->first()->kind)->toBe('general');
});

it('accepts a photo without text, and refuses an empty post', function () {
    Storage::fake('public');
    $u = wallMember();
    $this->actingAs($u)->post(route('wall.store'), ['images' => [UploadedFile::fake()->image('a.jpg')]])->assertSessionHasNoErrors();
    expect(DuaRequest::where('user_id', $u->id)->count())->toBe(1);
    $this->actingAs($u)->post(route('wall.store'), ['body' => ''])->assertSessionHasErrors('body');
});

it('app API: old build sending kind dua gets a general post, photo-only works', function () {
    Storage::fake('public');
    $u = wallMember();
    Sanctum::actingAs($u);
    $this->postJson('/api/v1/wall/dua', ['body' => 'x', 'kind' => 'dua'])->assertCreated();
    $this->postJson('/api/v1/wall/dua', ['images' => [UploadedFile::fake()->image('b.jpg')]])->assertCreated();
    $this->postJson('/api/v1/wall/dua', [])->assertStatus(422);
    expect(DuaRequest::where('user_id', $u->id)->pluck('kind')->unique()->all())->toBe(['general']);
});

it('reports old dua posts as general in the feed and keeps the Duas tab working', function () {
    $u = wallMember();
    DuaRequest::create(['user_id' => $u->id, 'kind' => 'dua', 'body' => 'old dua', 'status' => 'approved']);
    DuaRequest::create(['user_id' => $u->id, 'kind' => 'general', 'body' => 'a post', 'status' => 'approved']);
    Sanctum::actingAs($u);
    $items = $this->getJson('/api/v1/wall?tag=dua')->assertOk()->json('items');
    expect(collect($items)->pluck('kind')->unique()->all())->toBe(['general'])->and(count($items))->toBe(2);
});

it('says "your post" in reaction notifications', function () {
    $u = wallMember();
    $d = DuaRequest::create(['user_id' => $u->id, 'kind' => 'dua', 'body' => 'x', 'status' => 'approved']);
    $n = new ReactionReceived($d, wallMember(), 'like');
    expect($n->toArray($u)['message'])->toContain('your post')->not->toContain('dua');
});

it('counts any reaction for the daily react task', function () {
    $u = wallMember();
    $d = DuaRequest::create(['user_id' => wallMember()->id, 'kind' => 'general', 'body' => 'x', 'status' => 'approved']);
    Reaction::create(['user_id' => $u->id, 'reactable_type' => $d->getMorphClass(), 'reactable_id' => $d->id, 'type' => 'like']);
    expect(DB::table('member_daily_tasks')->where('user_id', $u->id)->where('task', 'ameen')->exists())->toBeTrue();
});
