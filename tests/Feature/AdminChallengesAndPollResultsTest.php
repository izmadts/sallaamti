<?php

use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use App\Models\CommunityPost;
use App\Models\CommunityPostPollVote;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

// Owner, 14 Dec 2026: admin sees poll votes (who voted for what) and manages
// Trends & Challenges from the panel instead of seeders.

function panelAdmin(): User
{
    test()->seed(RoleSeeder::class);
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->assignRole('admin');

    return $admin;
}

function pollPost(User $author): CommunityPost
{
    return CommunityPost::create([
        'title' => 'Which day for the dars?', 'body' => 'Vote', 'author_id' => $author->id,
        'status' => 'published', 'poll_options' => ['Friday', 'Sunday'],
    ]);
}

test('admin sees poll results with each voter and can download them', function () {
    $admin = panelAdmin();
    $post = pollPost($admin);
    $ali = User::factory()->create(['name' => 'Ali Voter']);
    $sara = User::factory()->create(['name' => 'Sara Voter']);
    CommunityPostPollVote::create(['community_post_id' => $post->id, 'user_id' => $ali->id, 'option_index' => 0]);
    CommunityPostPollVote::create(['community_post_id' => $post->id, 'user_id' => $sara->id, 'option_index' => 1]);

    $this->actingAs($admin)->get(route('admin.community-posts.index'))
        ->assertOk()->assertSee('Results (2)');

    $this->actingAs($admin)->get(route('admin.community-posts.poll-results', $post))
        ->assertOk()->assertSee('Ali Voter')->assertSee('Sara Voter')->assertSee('50%');

    $this->actingAs($admin)->get(route('admin.community-posts.poll-results', [$post, 'option' => 1]))
        ->assertOk()->assertSee('Sara Voter')->assertDontSee('Ali Voter');

    $csv = $this->actingAs($admin)->get(route('admin.community-posts.poll-results', [$post, 'format' => 'csv']))->assertOk();
    expect($csv->streamedContent())->toContain('Ali Voter')->toContain('Friday');
});

test('a post without a poll has no results page', function () {
    $admin = panelAdmin();
    $post = CommunityPost::create(['title' => 'T', 'body' => 'B', 'author_id' => $admin->id, 'status' => 'published']);

    $this->actingAs($admin)->get(route('admin.community-posts.poll-results', $post))->assertNotFound();
});

test('admin creates, edits, publishes and views a challenge', function () {
    Storage::fake('public');
    $admin = panelAdmin();

    $this->actingAs($admin)->post(route('admin.challenges.store'), [
        'title' => 'رمضان قرآن', 'title_en' => 'Ramadan Quran', 'category' => 'quran',
        'starts_on' => '2027-02-01', 'ends_on' => '2027-03-01', 'target_days' => 30,
        'window_type' => 'custom', 'window_start' => '05:00', 'window_end' => '09:30',
        'is_worship' => '1', 'cover' => UploadedFile::fake()->image('c.jpg', 800, 400),
    ])->assertRedirect();

    $c = Challenge::where('slug', 'ramadan-quran')->firstOrFail();
    expect($c->is_published)->toBeFalse()
        ->and($c->is_worship)->toBeTrue()
        ->and($c->window())->toBe(['05:00', '09:30']);
    Storage::disk('public')->assertExists($c->cover_path);

    $this->actingAs($admin)->get(route('admin.challenges.index'))->assertOk()->assertSee('Ramadan Quran');
    $this->actingAs($admin)->get(route('admin.challenges.edit', $c))->assertOk()->assertSee('09:30');

    $this->actingAs($admin)->put(route('admin.challenges.update', $c), [
        'title' => 'رمضان قرآن', 'title_en' => 'Ramadan Quran 2027', 'slug' => 'ramadan-quran', 'category' => 'quran',
        'starts_on' => '2027-02-01', 'target_days' => 29, 'window_type' => 'any', 'is_published' => '1',
    ])->assertRedirect(route('admin.challenges.show', 'ramadan-quran'));

    $c->refresh();
    expect($c->title_en)->toBe('Ramadan Quran 2027')
        ->and($c->target_days)->toBe(29)
        ->and($c->window())->toBeNull()
        ->and($c->ends_on)->toBeNull()
        ->and($c->is_published)->toBeTrue()
        ->and($c->published_at)->not->toBeNull();

    $member = User::factory()->create(['name' => 'Bilal Member']);
    ChallengeParticipant::create(['challenge_id' => $c->id, 'user_id' => $member->id, 'joined_at' => now(), 'days_done' => 5, 'current_streak' => 2, 'best_streak' => 3]);

    $this->actingAs($admin)->get(route('admin.challenges.show', $c))
        ->assertOk()->assertSee('Bilal Member')->assertSee('5 / 29 days');

    $this->actingAs($admin)->post(route('admin.challenges.toggle', $c))->assertRedirect();
    expect($c->fresh()->is_published)->toBeFalse();
});

test('a challenge with participants cannot be deleted, an empty one can', function () {
    $admin = panelAdmin();
    $busy = Challenge::create(['slug' => 'busy', 'title' => 'Busy', 'starts_on' => now(), 'target_days' => 10]);
    ChallengeParticipant::create(['challenge_id' => $busy->id, 'user_id' => User::factory()->create()->id, 'joined_at' => now()]);
    $empty = Challenge::create(['slug' => 'empty', 'title' => 'Empty', 'starts_on' => now(), 'target_days' => 10]);

    $this->actingAs($admin)->delete(route('admin.challenges.destroy', $busy))->assertSessionHas('error');
    expect(Challenge::whereKey($busy->id)->exists())->toBeTrue();

    $this->actingAs($admin)->delete(route('admin.challenges.destroy', $empty))->assertRedirect(route('admin.challenges.index'));
    expect(Challenge::whereKey($empty->id)->exists())->toBeFalse();
});

test('custom window needs both times and staff need the challenges permission', function () {
    $admin = panelAdmin();
    $this->actingAs($admin)->post(route('admin.challenges.store'), [
        'title' => 'X', 'category' => 'trend', 'starts_on' => '2027-01-01', 'target_days' => 10, 'window_type' => 'custom',
    ])->assertSessionHasErrors(['window_start', 'window_end']);

    PermissionCatalog::ensureSeeded();
    $role = Role::firstOrCreate(['name' => 'wall-staff', 'guard_name' => 'web']);
    $role->givePermissionTo('community-posts.view');
    $staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $staff->assignRole($role);

    $this->actingAs($staff)->get(route('admin.challenges.index'))->assertForbidden();

    $role->givePermissionTo('challenges.view');
    $this->actingAs($staff->fresh())->get(route('admin.challenges.index'))->assertOk()->assertDontSee('+ New challenge');
});
