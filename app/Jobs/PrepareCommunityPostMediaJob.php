<?php

namespace App\Jobs;

use App\Models\CommunityPost;
use App\Services\CommunityPostPublisher;
use App\Services\ImageOptimizer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

// Owner, 25 Dec 2026: "Publish par 504 aata hai". Social posting was already
// queued, but every photo was resized (GD, up to 1600px) inside the admin's
// request, and bulk upload takes up to 30 files, which ran past the gateway
// timeout. The request now only saves the uploaded files under
// community-posts/incoming/. This job resizes them, swaps the paths on the
// post, and only then sends the post to social media (when asked to), so the
// platforms get the small, optimised photos.
class PrepareCommunityPostMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const INCOMING = 'community-posts/incoming/';

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public CommunityPost $post, public bool $dispatchSocial = false)
    {
    }

    public static function hasIncoming(array $items): bool
    {
        foreach ($items as $item) {
            if (($item['type'] ?? null) === 'image' && str_starts_with($item['path'] ?? '', self::INCOMING)) {
                return true;
            }
        }

        return false;
    }

    public function handle(CommunityPostPublisher $publisher): void
    {
        $post = $this->post->fresh();
        if (!$post) {
            return;
        }

        $items = $post->mediaItems();
        $changed = false;

        foreach ($items as $i => $item) {
            if ($item['type'] !== 'image' || !str_starts_with($item['path'], self::INCOMING)) {
                continue;
            }

            $absolute = Storage::disk('public')->path($item['path']);
            if (!is_file($absolute)) {
                continue;
            }

            $file = new UploadedFile($absolute, basename($absolute), null, null, true);
            $items[$i]['path'] = ImageOptimizer::store($file, 'community-posts', 'public', maxDimension: 1600, quality: 82);
            Storage::disk('public')->delete($item['path']);
            $changed = true;
        }

        if ($changed) {
            $post->media = $items;
            $post->save();
        }

        $this->sendToSocial($publisher, $post);
    }

    // Resizing failed for good: the post keeps its original photos, and
    // still goes out to social media so it is not silently skipped.
    public function failed(\Throwable $e): void
    {
        $post = $this->post->fresh();
        if ($post) {
            $this->sendToSocial(app(CommunityPostPublisher::class), $post);
        }
    }

    private function sendToSocial(CommunityPostPublisher $publisher, CommunityPost $post): void
    {
        if ($this->dispatchSocial && $post->status === 'published') {
            $publisher->dispatchSocialPosts($post);
        }
    }
}
