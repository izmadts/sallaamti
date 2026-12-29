<?php

namespace Tests\Feature;

use App\Jobs\PrepareCommunityPostMediaJob;
use App\Jobs\PublishCommunityPostToSocialJob;
use App\Models\CommunityPost;
use App\Models\SocialAccount;
use App\Models\SocialPostDispatch;
use App\Models\User;
use App\Services\SocialPublishing\FacebookPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

// Owner, 25 Dec 2026: Instagram "failed" that later posted anyway, duplicate
// posts on retry, only the first photo going out, and 504s on Publish.
class SocialPostingReliabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Sleep::fake();
    }

    private function makePost(array $paths): CommunityPost
    {
        $author = User::factory()->create();
        $post = CommunityPost::create([
            'author_id' => $author->id, 'title' => 'Test post', 'body' => 'Body',
            'status' => 'published', 'published_at' => now(), 'social_targets' => ['instagram'],
        ]);
        $post->update(['media' => array_map(fn ($p) => ['type' => 'image', 'path' => $p], $paths)]);

        return $post;
    }

    private function account(string $platform): SocialAccount
    {
        return SocialAccount::create([
            'platform' => $platform, 'display_name' => 'Test', 'external_account_id' => '111',
            'access_token' => 'test-token', 'status' => 'connected',
        ]);
    }

    private function dispatchFor(CommunityPost $post, SocialAccount $account): SocialPostDispatch
    {
        return SocialPostDispatch::create([
            'community_post_id' => $post->id, 'platform' => $account->platform,
            'social_account_id' => $account->id, 'status' => 'queued',
        ]);
    }

    public function test_instagram_still_processing_stays_queued_and_the_next_check_publishes_the_same_container(): void
    {
        $post = $this->makePost(['community-posts/a.jpg', 'community-posts/b.jpg']);
        $account = $this->account('instagram');
        $dispatch = $this->dispatchFor($post, $account);

        $status = 'IN_PROGRESS';
        $created = 0;
        Http::fake(function (Request $request) use (&$status, &$created) {
            if (str_ends_with($request->url(), '/media_publish')) {
                return Http::response(['id' => 'ig-post-1']);
            }
            if (str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/media')) {
                $created++;

                return Http::response(['id' => 'container-' . $created]);
            }

            return Http::response(['status_code' => $status]);
        });

        (new PublishCommunityPostToSocialJob($dispatch))->handle();

        $dispatch->refresh();
        $this->assertSame('queued', $dispatch->status);
        $this->assertSame('container-3', $dispatch->container_id); // 2 carousel photos + the carousel
        $this->assertSame(3, $created);

        $status = 'FINISHED';
        (new PublishCommunityPostToSocialJob($dispatch))->handle();

        $dispatch->refresh();
        $this->assertSame('sent', $dispatch->status);
        $this->assertSame('ig-post-1', $dispatch->external_post_id);
        $this->assertSame(3, $created, 'no second upload');

        Http::assertSent(fn (Request $r) => ($r['media_type'] ?? null) === 'CAROUSEL' && $r['children'] === 'container-1,container-2');
    }

    // Owner, 29 Dec 2026 (A4): a photo that is ready within seconds goes out
    // in the same run, not on the next queue run 5 minutes later.
    public function test_instagram_waits_a_few_seconds_and_posts_in_the_same_run(): void
    {
        $post = $this->makePost(['community-posts/a.jpg']);
        $dispatch = $this->dispatchFor($post, $this->account('instagram'));

        $checks = 0;
        Http::fake(function (Request $request) use (&$checks) {
            if (str_ends_with($request->url(), '/media_publish')) {
                return Http::response(['id' => 'ig-post-9']);
            }
            if (str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/media')) {
                return Http::response(['id' => 'container-9']);
            }
            $checks++;

            return Http::response(['status_code' => $checks < 3 ? 'IN_PROGRESS' : 'FINISHED']);
        });

        (new PublishCommunityPostToSocialJob($dispatch))->handle();

        $dispatch->refresh();
        $this->assertSame('sent', $dispatch->status);
        $this->assertSame('ig-post-9', $dispatch->external_post_id);
        $this->assertSame(3, $checks);
        Sleep::assertSleptTimes(2);
    }

    public function test_a_sent_dispatch_is_never_posted_again(): void
    {
        $post = $this->makePost(['community-posts/a.jpg']);
        $dispatch = $this->dispatchFor($post, $this->account('instagram'));
        $dispatch->update(['status' => 'sent', 'external_post_id' => 'ig-1']);
        Http::fake();

        (new PublishCommunityPostToSocialJob($dispatch))->handle();

        Http::assertNothingSent();
    }

    public function test_facebook_posts_every_photo(): void
    {
        $post = $this->makePost(['community-posts/a.jpg', 'community-posts/b.jpg', 'community-posts/c.jpg']);
        $n = 0;
        Http::fake(function (Request $request) use (&$n) {
            return str_ends_with($request->url(), '/photos')
                ? Http::response(['id' => 'photo-' . (++$n)])
                : Http::response(['id' => 'page_feed-1']);
        });

        $result = app(FacebookPublisher::class)->publish($post, $this->account('facebook'));

        $this->assertTrue($result['success']);
        Http::assertSentCount(4);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/feed')
            && $r['attached_media[2]'] === json_encode(['media_fbid' => 'photo-3']));
    }

    public function test_publish_saves_photos_fast_and_resizes_them_in_a_queued_job(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
        \Spatie\Permission\Models\Role::findOrCreate('admin');
        $admin->assignRole('admin');

        $this->actingAs($admin)->post(route('admin.community-posts.store'), [
            'title' => 'Photo post', 'body' => 'Hello', 'publish' => '1',
            'media' => [\Illuminate\Http\UploadedFile::fake()->image('one.jpg', 2400, 1800)],
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.community-posts.index'));

        $post = CommunityPost::latest('id')->first();
        $this->assertStringStartsWith(PrepareCommunityPostMediaJob::INCOMING, $post->mediaItems()[0]['path']);
        Queue::assertPushed(PrepareCommunityPostMediaJob::class, fn ($job) => $job->dispatchSocial === true);

        (new PrepareCommunityPostMediaJob($post, false))->handle(app(\App\Services\CommunityPostPublisher::class));

        $path = $post->fresh()->mediaItems()[0]['path'];
        $this->assertStringStartsNotWith(PrepareCommunityPostMediaJob::INCOMING, $path);
        Storage::disk('public')->assertExists($path);
        $this->assertSame([], Storage::disk('public')->files(rtrim(PrepareCommunityPostMediaJob::INCOMING, '/')));
    }
}
