<?php

use App\Models\Comment;
use App\Models\DuaRequest;
use App\Models\Reaction;
use App\Models\User;
use App\Notifications\CommentReceived;
use App\Notifications\FollowActivity;
use App\Notifications\NewPostFromFollowed;
use App\Notifications\ReactionReceived;
use App\Services\MemberSocial;
use App\Support\SocialPush;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

// Levels plan, Phase 2 (owner, 5 Dec 2026): public profile, follow, privacy,
// block, mute, and the Wall changes that go with them.

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    Notification::fake();
    Cache::flush();
});
afterEach(fn () => Carbon::setTestNow());

function member(array $a = []): User
{
    return User::factory()->create(['is_active' => true, 'email_verified_at' => now()] + $a);
}

test('a woman\'s profile is for followers and her photo is hidden by default; a man\'s is open', function () {
    $w = member(['gender' => 'female']);
    $m = member(['gender' => 'male']);
    expect(MemberSocial::privacy($w))->toMatchArray(['profile_visibility' => 'followers', 'photo_visibility' => 'nobody', 'follow_policy' => 'approval'])
        ->and(MemberSocial::privacy($m))->toMatchArray(['profile_visibility' => 'everyone', 'photo_visibility' => 'everyone', 'follow_policy' => 'everyone']);

    $viewer = member();
    $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/members/{$w->id}")->assertOk()
        ->assertJsonPath('profile.can_view', false)->assertJsonPath('profile.posts', []);
    $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/members/{$m->id}")->assertOk()
        ->assertJsonPath('profile.can_view', true);
});

test('follow needs approval when the member asks for it, and the request can be accepted', function () {
    $w = member(['gender' => 'female']);
    $f = member();

    $this->actingAs($f, 'sanctum')->postJson("/api/v1/members/{$w->id}/follow")->assertOk()->assertJsonPath('follow_status', 'pending');
    Notification::assertSentTo($w, FollowActivity::class, fn ($n) => $n->kind === 'request');

    $this->actingAs($w, 'sanctum')->getJson('/api/v1/me/follow-requests')->assertJsonPath('requests.0.id', $f->id);
    $this->actingAs($w, 'sanctum')->postJson("/api/v1/members/{$f->id}/follow-request", ['accept' => true])->assertOk();
    Notification::assertSentTo($f, FollowActivity::class, fn ($n) => $n->kind === 'accepted');

    $this->actingAs($f, 'sanctum')->getJson("/api/v1/members/{$w->id}")->assertJsonPath('profile.can_view', true)
        ->assertJsonPath('profile.follow_status', 'accepted')->assertJsonPath('profile.counts.followers', 1);
});

test('the profile never shows Nikah or worship challenges', function () {
    $m = member(['gender' => 'male']);
    \App\Models\NikahProfile::unguarded(fn () => null);
    $p = MemberSocial::profile($m, member(), 'ur');
    expect(collect($p['modules'])->pluck('key')->all())->not->toContain('nikah')
        ->and(collect($p['badges'])->pluck('code')->filter(fn ($c) => str_starts_with($c, 'challenge_rijal'))->all())->toBe([]);
});

test('blocking ends follows, hides the posts and the profile', function () {
    $a = member(['gender' => 'male']);
    $b = member(['gender' => 'male']);
    MemberSocial::follow($b, $a);
    DuaRequest::create(['user_id' => $a->id, 'kind' => 'general', 'body' => 'Hello from A', 'status' => 'approved']);

    $this->actingAs($b, 'sanctum')->getJson('/api/v1/wall')->assertJsonFragment(['body' => 'Hello from A']);
    $this->actingAs($a, 'sanctum')->postJson("/api/v1/members/{$b->id}/block")->assertJsonPath('is_blocked', true);

    expect(MemberSocial::followStatus($b, $a))->toBe('none');
    $this->actingAs($b, 'sanctum')->getJson('/api/v1/wall')->assertJsonMissing(['body' => 'Hello from A']);
    $this->actingAs($b, 'sanctum')->getJson("/api/v1/members/{$a->id}")->assertNotFound();
});

test('the Following tab shows only people I follow, and mute hides them', function () {
    $me = member();
    $a = member(['gender' => 'male']);
    $c = member(['gender' => 'male']);
    DuaRequest::create(['user_id' => $a->id, 'kind' => 'general', 'body' => 'Post A', 'status' => 'approved']);
    DuaRequest::create(['user_id' => $c->id, 'kind' => 'general', 'body' => 'Post C', 'status' => 'approved']);
    MemberSocial::follow($me, $a);

    $this->actingAs($me, 'sanctum')->getJson('/api/v1/wall?tag=following')
        ->assertJsonFragment(['body' => 'Post A'])->assertJsonMissing(['body' => 'Post C']);

    MemberSocial::toggle($me, $c, 'mute');
    $this->actingAs($me, 'sanctum')->getJson('/api/v1/wall')->assertJsonMissing(['body' => 'Post C']);
});

test('new members are reviewed, Level 3 posts go straight up and followers hear about it', function () {
    $new = member();
    $this->actingAs($new, 'sanctum')->postJson('/api/v1/wall/dua', ['body' => 'First post', 'kind' => 'general'])
        ->assertCreated()->assertJsonPath('status', 'pending');

    $old = member(['gender' => 'male', 'created_at' => now()->subDays(400)]); // membership stars reach Level 3
    $fan = member();
    MemberSocial::follow($fan, $old);
    $this->actingAs($old, 'sanctum')->postJson('/api/v1/wall/dua', ['body' => 'Straight up', 'kind' => 'general'])
        ->assertCreated()->assertJsonPath('status', 'approved');
    Notification::assertSentTo($fan, NewPostFromFollowed::class);
    expect(DuaRequest::where('body', 'Straight up')->value('kind'))->toBe('general');
});

test('reactions are gathered into one notification an hour, and Like is a reaction', function () {
    $author = member();
    $post = DuaRequest::create(['user_id' => $author->id, 'body' => 'x', 'status' => 'approved']);
    foreach ([member(), member(), member()] as $r) {
        $this->actingAs($r, 'sanctum')->postJson("/api/v1/wall/dua/{$post->id}/react", ['type' => 'like'])->assertOk();
    }
    Notification::assertSentToTimes($author, ReactionReceived::class, 1);
    expect(Reaction::where('type', 'like')->count())->toBe(3);
});

test('@mention in a comment notifies that member', function () {
    $author = member(['name' => 'Ahmad Raza']);
    $other = member(['name' => 'Bilal Khan']);
    $writer = member();
    $post = DuaRequest::create(['user_id' => $author->id, 'body' => 'x', 'status' => 'approved']);
    Comment::create(['commentable_type' => DuaRequest::class, 'commentable_id' => $post->id, 'user_id' => $other->id, 'body' => 'Ameen']);

    $this->actingAs($writer, 'sanctum')->postJson("/api/v1/wall/dua/{$post->id}/comments", ['body' => 'JazakAllah @Bilal Khan'])->assertCreated();
    Notification::assertSentTo($other, CommentReceived::class, fn ($n) => $n->mention === true);
    Notification::assertSentTo($author, CommentReceived::class, fn ($n) => $n->mention === false);
});

test('no push between 11 pm and Fajr', function () {
    expect(SocialPush::quiet(Carbon::parse('2026-12-06 23:30', 'Asia/Karachi')))->toBeTrue()
        ->and(SocialPush::quiet(Carbon::parse('2026-12-07 04:50', 'Asia/Karachi')))->toBeTrue()
        ->and(SocialPush::quiet(Carbon::parse('2026-12-07 07:00', 'Asia/Karachi')))->toBeFalse();
});

test('the website profile page and privacy form work', function () {
    $m = member(['gender' => 'male', 'name' => 'Usman Ali']);
    $this->get("/members/{$m->id}")->assertOk()->assertSee('Usman Ali');

    $this->actingAs($m)->patch('/profile/privacy', [
        'profile_visibility' => 'nobody', 'photo_visibility' => 'followers', 'follow_policy' => 'approval', 'show_achievements' => '1',
    ])->assertRedirect();
    expect($m->fresh()->profile_visibility)->toBe('nobody');
    $this->actingAs(member())->get("/members/{$m->id}")->assertOk()->assertSee('🔒', false);
    $this->actingAs($m)->get('/profile')->assertOk()->assertSee('Profile and privacy');
});

test('the app can set the profile bio, and the profile shows it', function () {
    $m = member(['gender' => 'male']);
    $this->actingAs($m, 'sanctum')->patchJson('/api/v1/me/privacy', ['public_bio' => '  Quran student from Lahore  '])
        ->assertOk()->assertJsonPath('privacy.bio', 'Quran student from Lahore');
    $this->actingAs(member(), 'sanctum')->getJson("/api/v1/members/{$m->id}")->assertJsonPath('profile.bio', 'Quran student from Lahore');
    $this->actingAs($m, 'sanctum')->patchJson('/api/v1/me/privacy', ['public_bio' => str_repeat('x', 301)])->assertStatus(422);
});

test('certificate titles never come out empty in either language', function () {
    expect(MemberSocial::titleFor('توحید · Tawheed', 'en'))->toBe('Tawheed')
        ->and(MemberSocial::titleFor('توحید · Tawheed', 'ur'))->toBe('توحید')
        ->and(MemberSocial::titleFor('Quran Course · ', 'en'))->toBe('Quran Course')
        ->and(MemberSocial::titleFor('Sallaamti Volunteer ID', 'en'))->toBe('Sallaamti Volunteer ID');
});
