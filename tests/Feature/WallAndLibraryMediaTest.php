<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\CommunityPost;
use App\Models\LibraryItem;
use App\Models\User;
use App\Services\ImageOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Owner, 29 Nov 2026: GIFs keep their animation, wall comments + views in
// the feed, and audio books in the Library.
class WallAndLibraryMediaTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        Storage::fake('public');
    }

    private function makeUser(?string $role = null): User
    {
        self::$seq++;
        $user = User::create([
            'name' => 'Media Test ' . self::$seq,
            'email' => 'media-' . self::$seq . '@example.test',
            'password' => Hash::make('password'),
        ]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    public function test_gifs_are_stored_as_gif_not_flattened_to_jpeg(): void
    {
        $gif = UploadedFile::fake()->createWithContent('funny.gif', base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));

        $path = ImageOptimizer::store($gif, 'community-posts', 'public');

        $this->assertStringEndsWith('.gif', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_feed_shows_latest_comments_and_counts_each_viewer_once(): void
    {
        $admin = $this->makeUser('admin');
        $post = CommunityPost::create(['author_id' => $admin->id, 'title' => 'Post', 'body' => 'Body']);
        $post->forceFill(['status' => 'published', 'published_at' => now()])->save();
        foreach (['first', 'second', 'third'] as $body) {
            Comment::create(['commentable_type' => CommunityPost::class, 'commentable_id' => $post->id, 'user_id' => $admin->id, 'body' => $body]);
        }
        $viewer = $this->makeUser();

        $item = collect($this->actingAs($viewer)->getJson('/api/v1/wall')->assertOk()->json('items'))->firstWhere('id', $post->id);
        $this->assertCount(2, $item['latest_comments']);
        $this->assertSame(3, $item['comments_count']);
        $this->assertSame(1, $item['views_count']);

        // Same member again: still one view. Another member: two.
        $this->actingAs($viewer)->getJson('/api/v1/wall');
        $this->assertSame(1, $post->fresh()->views_count);
        $this->actingAs($this->makeUser())->getJson('/api/v1/wall');
        $this->assertSame(2, $post->fresh()->views_count);
    }

    public function test_merged_feed_keeps_pinned_first_then_newest_and_pages(): void
    {
        $admin = $this->makeUser('admin');
        $member = $this->makeUser();
        $make = function (string $title, $at, bool $pinned = false) use ($admin) {
            $p = CommunityPost::create(['author_id' => $admin->id, 'title' => $title, 'body' => 'b']);
            $p->forceFill(['status' => 'published', 'published_at' => $at, 'is_pinned' => $pinned])->save();

            return $p;
        };
        $old = $make('old', now()->subDays(5));
        $pinned = $make('pinned', now()->subDays(9), true);
        $dua = \App\Models\DuaRequest::create(['user_id' => $member->id, 'body' => 'dua', 'status' => 'approved']);
        $dua->forceFill(['created_at' => now()->subDays(2)])->save();
        for ($i = 0; $i < 9; $i++) {
            $make("new {$i}", now()->subHours($i + 1));
        }

        $first = collect($this->actingAs($member)->getJson('/api/v1/wall')->assertOk()->json('items'));
        $this->assertSame($pinned->id, $first[0]['id']);
        $this->assertCount(10, $first);
        $second = collect($this->actingAs($member)->getJson('/api/v1/wall?page=2')->json('items'));
        $this->assertSame([['dua', $dua->id], ['post', $old->id]], $second->map(fn ($i) => [$i['type'], $i['id']])->all());

        $this->actingAs($member)->get('/wall')->assertOk()->assertSee('pinned');
    }

    public function test_admin_can_add_an_audio_only_book_and_the_api_returns_it(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post(route('admin.library.store'), [
            'title' => 'Audio kitab', 'code' => '', 'slug' => '',
            'category' => array_key_first(LibraryItem::CATEGORIES),
            'language' => 'ur',
            'is_published' => 1,
            'audio' => UploadedFile::fake()->create('kitab.mp3', 500, 'audio/mpeg'),
        ])->assertRedirect(route('admin.library.index'));

        $item = LibraryItem::firstOrFail();
        $this->assertNull($item->file_path);
        $this->assertNotNull($item->audio_path);

        $this->getJson('/api/v1/library/' . $item->slug)
            ->assertOk()
            ->assertJsonPath('item.has_audio', true)
            ->assertJsonPath('item.has_pdf', false)
            ->assertJsonPath('item.pdf_url', null);

        $this->get(route('library.show', $item))->assertOk()->assertSee('<audio', false);
    }

    public function test_a_book_needs_a_pdf_or_an_audio_file(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post(route('admin.library.store'), [
            'title' => 'Empty', 'code' => '', 'slug' => '',
            'category' => array_key_first(LibraryItem::CATEGORIES),
            'language' => 'ur',
        ])->assertSessionHasErrors('file');
    }
}
