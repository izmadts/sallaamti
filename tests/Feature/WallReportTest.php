<?php

use App\Models\Comment;
use App\Models\CommunityPost;
use App\Models\DuaRequest;
use App\Models\User;
use App\Models\WallReport;
use Laravel\Sanctum\Sanctum;

// Owner, 29 Dec 2026 (W1 + W2): report posts and comments, 3 reports hide
// them, newer members' links / phone numbers in comments wait for the admin,
// the admin can stop someone posting.

function reportMember(int $level = 1): User
{
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $u->forceFill(['journey_level' => $level])->save();

    return $u;
}

function reportAdmin(): User
{
    test()->seed(\Database\Seeders\RoleSeeder::class);
    $a = reportMember(10);
    $a->assignRole('admin');

    return $a;
}

it('hides a member post after 3 different reports, once per member', function () {
    $author = reportMember(5);
    $post = DuaRequest::create(['user_id' => $author->id, 'body' => 'post', 'status' => 'approved']);
    [$a, $b, $c] = [reportMember(), reportMember(), reportMember()];

    Sanctum::actingAs($a);
    $this->postJson("/api/v1/wall/dua/{$post->id}/report", ['reason' => 'abuse'])->assertOk()->assertJsonPath('hidden', false);
    // The same member again: counted once.
    $this->postJson("/api/v1/wall/dua/{$post->id}/report", ['reason' => 'spam'])->assertOk()->assertJsonPath('hidden', false);
    Sanctum::actingAs($b);
    $this->postJson("/api/v1/wall/dua/{$post->id}/report", ['reason' => 'fraud', 'note' => 'asks for money'])->assertOk();
    expect($post->fresh()->status)->toBe('approved');

    $this->actingAs($c)->postJson(route('wall.report'), ['type' => 'dua', 'id' => $post->id, 'reason' => 'indecent'])
        ->assertOk()->assertJsonPath('hidden', true);
    expect($post->fresh()->status)->toBe('hidden')
        ->and(WallReport::where('item_type', 'dua')->count())->toBe(3);
});

it('refuses own posts, unknown reasons and missing items', function () {
    $author = reportMember(5);
    $post = DuaRequest::create(['user_id' => $author->id, 'body' => 'post', 'status' => 'approved']);
    Sanctum::actingAs($author);
    $this->postJson("/api/v1/wall/dua/{$post->id}/report", ['reason' => 'abuse'])->assertStatus(422);
    Sanctum::actingAs(reportMember());
    $this->postJson("/api/v1/wall/dua/{$post->id}/report", ['reason' => 'nonsense'])->assertStatus(422);
    $this->postJson('/api/v1/wall/dua/999999/report', ['reason' => 'abuse'])->assertStatus(422);
    $this->getJson('/api/v1/wall/report-reasons')->assertOk()->assertJsonCount(6, 'reasons');
});

it('hides a reported comment at 3 reports; an admin post is never hidden by reports', function () {
    $admin = reportAdmin();
    $news = CommunityPost::create(['author_id' => $admin->id, 'title' => 'News', 'body' => 'b', 'status' => 'published']);
    $comment = Comment::create(['commentable_type' => CommunityPost::class, 'commentable_id' => $news->id, 'user_id' => reportMember()->id, 'body' => 'rude']);

    foreach (range(1, 3) as $i) {
        Sanctum::actingAs(reportMember());
        $this->postJson("/api/v1/wall/comments/{$comment->id}/report", ['reason' => 'abuse'])->assertOk();
        $this->postJson("/api/v1/wall/post/{$news->id}/report", ['reason' => 'wrong_deen'])->assertOk();
    }

    expect($comment->fresh()->status)->toBe('hidden')
        ->and($news->fresh()->status)->toBe('published');
});

it('admin keeps or removes a reported item from the Reports page', function () {
    $admin = reportAdmin();
    $post = DuaRequest::create(['user_id' => reportMember(4)->id, 'body' => 'post text here', 'status' => 'approved']);
    foreach (range(1, 3) as $i) {
        $this->actingAs(reportMember())->postJson(route('wall.report'), ['type' => 'dua', 'id' => $post->id, 'reason' => 'spam']);
    }
    expect($post->fresh()->status)->toBe('hidden');

    $this->actingAs($admin)->get(route('admin.wall.reports'))->assertOk()->assertSee('post text here')->assertSee('Hidden now');
    $this->actingAs($admin)->post(route('admin.wall.reports.resolve'), ['type' => 'dua', 'id' => $post->id, 'decision' => 'kept'])->assertSessionHas('status');
    expect($post->fresh()->status)->toBe('approved')
        ->and(WallReport::where('status', 'open')->count())->toBe(0)
        ->and(WallReport::where('status', 'kept')->count())->toBe(3);

    $other = DuaRequest::create(['user_id' => reportMember(4)->id, 'body' => 'bad', 'status' => 'approved']);
    $this->actingAs(reportMember())->postJson(route('wall.report'), ['type' => 'dua', 'id' => $other->id, 'reason' => 'abuse']);
    $this->actingAs($admin)->post(route('admin.wall.reports.resolve'), ['type' => 'dua', 'id' => $other->id, 'decision' => 'removed']);
    expect($other->fresh()->status)->toBe('hidden');
});

it('a newer member comment with a phone or link waits for the admin; Level 3 goes live', function () {
    $admin = reportAdmin();
    $post = DuaRequest::create(['user_id' => reportMember(5)->id, 'body' => 'post', 'status' => 'approved']);

    $newbie = reportMember(1);
    Sanctum::actingAs($newbie);
    $this->postJson("/api/v1/wall/dua/{$post->id}/comments", ['body' => 'call me 0300 123 4567'])
        ->assertCreated()->assertJsonPath('comment.status', 'pending')->assertJsonStructure(['message']);
    $this->postJson("/api/v1/wall/dua/{$post->id}/comments", ['body' => 'Ameen'])->assertCreated()->assertJsonPath('comment.status', 'visible');
    $this->actingAs($newbie)->postJson(route('wall.comments.store', $post), ['body' => 'see www.example.com'])
        ->assertOk()->assertJsonPath('message', fn ($m) => is_string($m) && $m !== '');

    Sanctum::actingAs(reportMember(3));
    $this->postJson("/api/v1/wall/dua/{$post->id}/comments", ['body' => 'my number 03001234567'])->assertJsonPath('comment.status', 'visible');

    // Others don't see the waiting ones.
    $visible = collect($this->getJson("/api/v1/wall/dua/{$post->id}/comments")->json('comments'))->pluck('body')->all();
    expect($visible)->not->toContain('call me 0300 123 4567');

    // Editing a live comment to add a number sends it back to the admin.
    $live = Comment::where('body', 'Ameen')->first();
    Sanctum::actingAs($newbie);
    $this->patchJson("/api/v1/wall/comments/{$live->id}", ['body' => 'Ameen, whatsapp 0321-7654321'])->assertOk();
    expect($live->fresh()->status)->toBe('pending');

    $waiting = Comment::where('body', 'call me 0300 123 4567')->first();
    $this->actingAs($admin)->get(route('admin.wall.comments'))->assertOk()->assertSee('call me 0300 123 4567');
    $this->actingAs($admin)->post(route('admin.wall.comments.approve', $waiting))->assertSessionHas('status');
    expect($waiting->fresh()->status)->toBe('visible');
});

it('a blocked member cannot post or comment until the date', function () {
    $admin = reportAdmin();
    $m = reportMember(5);
    $post = DuaRequest::create(['user_id' => reportMember(5)->id, 'body' => 'post', 'status' => 'approved']);

    $this->actingAs($admin)->post(route('admin.wall.members.block', $m), ['days' => 7])->assertSessionHas('status');
    Sanctum::actingAs($m->fresh());
    $this->postJson("/api/v1/wall/dua/{$post->id}/comments", ['body' => 'hi'])->assertStatus(422)->assertJsonValidationErrors('body');
    $this->postJson('/api/v1/wall/dua', ['body' => 'new post'])->assertStatus(422);
    $this->actingAs($m->fresh())->post(route('wall.store'), ['body' => 'web post'])->assertSessionHasErrors('body');

    $this->actingAs($admin)->post(route('admin.wall.members.block', $m), ['days' => 0]);
    Sanctum::actingAs($m->fresh());
    $this->postJson("/api/v1/wall/dua/{$post->id}/comments", ['body' => 'hi'])->assertCreated();
});

it('reports go when the post or comment is deleted', function () {
    $post = DuaRequest::create(['user_id' => reportMember(5)->id, 'body' => 'post', 'status' => 'approved']);
    $this->actingAs(reportMember())->postJson(route('wall.report'), ['type' => 'dua', 'id' => $post->id, 'reason' => 'spam'])->assertOk();
    $post->delete();
    expect(WallReport::count())->toBe(0);
});

it('the website shows Report buttons to others, not on own posts', function () {
    $author = reportMember(5);
    $post = DuaRequest::create(['user_id' => $author->id, 'body' => 'hello wall', 'status' => 'approved']);
    $this->actingAs(reportMember())->get(route('wall.dua.show', $post))->assertOk()->assertSee('data-report', false)->assertSee('wall-report-dialog', false);
    $this->actingAs($author)->get(route('wall.dua.show', $post))->assertOk()->assertDontSee('data-type="dua" data-id="' . $post->id . '"', false);
});

it('tells the app which posts are the member\'s own (is_mine), so Report shows only on others\' posts', function () {
    $author = reportMember(5);
    $post = DuaRequest::create(['user_id' => $author->id, 'body' => 'post', 'status' => 'approved', 'is_anonymous' => true]);

    Sanctum::actingAs($author);
    $this->getJson("/api/v1/wall/dua/{$post->id}")->assertOk()->assertJsonPath('item.is_mine', true);
    Sanctum::actingAs(reportMember());
    $this->getJson("/api/v1/wall/dua/{$post->id}")->assertOk()->assertJsonPath('item.is_mine', false)->assertJsonPath('item.author', null);
});
