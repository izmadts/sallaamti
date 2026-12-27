<?php

use App\Models\Comment;
use App\Models\DuaRequest;
use App\Models\User;
use App\Support\WallText;

it('turns long links into short chips and keeps text escaped', function () {
    $html = WallText::render("<b>hi</b> see https://www.sallaamti.com/blog/a-very-long-blog-post-slug-for-testing-xyz #Nikah");
    expect($html)->toContain('&lt;b&gt;hi&lt;/b&gt;')
        ->and($html)->toContain('class="wall-link"')
        ->and($html)->toContain('sallaamti.com/')
        ->and($html)->toContain('class="wall-tag">#Nikah</a>')
        ->and($html)->not->toContain('<b>');
});

it('opens outside links in a new tab with nofollow', function () {
    expect(WallText::render('https://example.com/x'))->toContain('rel="nofollow noopener"');
});

it('attaches the two latest comments as a preview', function () {
    $u = User::factory()->create();
    $dua = DuaRequest::create(['user_id' => $u->id, 'kind' => 'dua', 'body' => 'x', 'status' => 'approved']);
    foreach (['one', 'two', 'three'] as $b) {
        Comment::create(['commentable_type' => $dua->getMorphClass(), 'commentable_id' => $dua->id, 'user_id' => $u->id, 'body' => $b, 'status' => 'visible']);
    }
    WallText::attachPreviewComments([$dua]);
    expect($dua->preview_comments->pluck('body')->all())->toBe(['two', 'three']);
});

it('lets only the writer edit a comment', function () {
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $other = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $dua = DuaRequest::create(['user_id' => $u->id, 'kind' => 'dua', 'body' => 'x', 'status' => 'approved']);
    $c = Comment::create(['commentable_type' => $dua->getMorphClass(), 'commentable_id' => $dua->id, 'user_id' => $u->id, 'body' => 'old', 'status' => 'visible']);

    $this->actingAs($other)->patchJson(route('comments.update', $c), ['body' => 'hack'])->assertForbidden();
    $this->actingAs($u)->patchJson(route('comments.update', $c), ['body' => 'new text'])->assertOk()->assertJson(['body' => 'new text']);
    expect($c->fresh()->body)->toBe('new text');
});

it('renders the wall with the new cards', function () {
    $u = User::factory()->create();
    DuaRequest::create(['user_id' => $u->id, 'kind' => 'general', 'body' => 'hello wall', 'status' => 'approved']);
    $this->get(route('wall.index'))->assertOk()->assertSee('hello wall')->assertSee('data-wall-card', false);
});

it('lets the writer edit a comment from the app API and marks can_edit', function () {
    $u = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $other = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $dua = DuaRequest::create(['user_id' => $u->id, 'kind' => 'dua', 'body' => 'x', 'status' => 'approved']);
    $c = Comment::create(['commentable_type' => $dua->getMorphClass(), 'commentable_id' => $dua->id, 'user_id' => $u->id, 'body' => 'old', 'status' => 'visible']);

    \Laravel\Sanctum\Sanctum::actingAs($other);
    $this->patchJson('/api/v1/wall/comments/' . $c->id, ['body' => 'hack'])->assertForbidden();

    \Laravel\Sanctum\Sanctum::actingAs($u);
    $this->patchJson('/api/v1/wall/comments/' . $c->id, ['body' => 'fixed'])
        ->assertOk()->assertJsonPath('comment.body', 'fixed')->assertJsonPath('comment.can_edit', true);
});

it('opens a post on its own page with comments shown and a link from the feed', function () {
    $u = User::factory()->create();
    $dua = DuaRequest::create(['user_id' => $u->id, 'kind' => 'general', 'body' => 'my own page', 'status' => 'approved']);
    Comment::create(['commentable_type' => $dua->getMorphClass(), 'commentable_id' => $dua->id, 'user_id' => $u->id, 'body' => 'first comment here', 'status' => 'visible']);

    $this->get(route('wall.index'))->assertOk()->assertSee(route('wall.dua.show', $dua), false);
    $this->get(route('wall.dua.show', $dua))->assertOk()
        ->assertSee('my own page')->assertSee('first comment here')->assertSee('data-detail', false)->assertSee('id="comments"', false);
});

// Production log 26-27 Dec: "Call to a member function avatarUrl() on null"
// in comment-item.blade.php when a comment's writer had been deleted.
it('still opens a post when a comment writer account is gone', function () {
    $u = User::factory()->create();
    $dua = DuaRequest::create(['user_id' => $u->id, 'kind' => 'general', 'body' => 'post with orphan comment', 'status' => 'approved']);
    $c = Comment::create(['commentable_type' => $dua->getMorphClass(), 'commentable_id' => $dua->id, 'user_id' => $u->id, 'body' => 'orphan words', 'status' => 'visible']);
    Comment::create(['commentable_type' => $dua->getMorphClass(), 'commentable_id' => $dua->id, 'user_id' => $u->id, 'parent_id' => $c->id, 'body' => 'orphan reply', 'status' => 'visible']);
    // Live has no foreign keys, so the writer can be gone; the test SQLite
    // won't allow that row, so render the comment as if its user were missing.
    $comment = $c->fresh();
    $reply = $comment->replies()->first();
    $reply->setRelation('user', null);
    $comment->setRelation('user', null)->setRelation('replies', collect([$reply]));

    $html = view('dua-wall.partials.comment-item', ['comment' => $comment, 'storeUrl' => '/x'])->render();
    expect($html)->toContain('orphan words')->and($html)->toContain('orphan reply');
});

it('shows only the opened post on its page, not other Wall posts', function () {
    $u = User::factory()->create();
    $dua = DuaRequest::create(['user_id' => $u->id, 'kind' => 'general', 'body' => 'the opened one', 'status' => 'approved']);
    DuaRequest::create(['user_id' => $u->id, 'kind' => 'general', 'body' => 'some other post', 'status' => 'approved']);
    $this->get(route('wall.dua.show', $dua))->assertOk()->assertSee('the opened one')->assertDontSee('some other post');
});

it('shows a post that has only one video or one photo in its media list', function () {
    $u = User::factory()->create();
    \App\Models\CommunityPost::create(['title' => 'One video', 'body' => 'x', 'status' => 'published', 'published_at' => now(), 'created_by' => $u->id,
        'media' => [['type' => 'video', 'path' => 'community-posts/videos/one.mp4']]]);
    \App\Models\CommunityPost::create(['title' => 'One photo', 'body' => 'y', 'status' => 'published', 'published_at' => now(), 'created_by' => $u->id,
        'media' => [['type' => 'image', 'path' => 'community-posts/one.jpg']]]);
    $this->get(route('wall.index'))->assertOk()->assertSee('community-posts/videos/one.mp4', false)->assertSee('community-posts/one.jpg', false);
});
