<?php

namespace App\Services\SocialPublishing;

use App\Models\CommunityPost;
use App\Models\SocialAccount;
use App\Services\SocialPublishing\Concerns\FormatsPostContent;
use App\Services\SocialPublishing\Contracts\SocialPublisher;
use Illuminate\Support\Facades\Http;

class FacebookPublisher implements SocialPublisher
{
    use FormatsPostContent;

    private const GRAPH_VERSION = 'v19.0';

    // Facebook accepts many more, but a feed post with more is unwieldy.
    private const MAX_PHOTOS = 20;

    public function publish(CommunityPost $post, SocialAccount $account): array
    {
        $pageId = $account->external_account_id;
        $base = 'https://graph.facebook.com/' . self::GRAPH_VERSION . "/{$pageId}";

        if ($videoUrl = $this->videoUrl($post)) {
            $response = Http::timeout(30)->asForm()->post("{$base}/videos", [
                'file_url' => $videoUrl,
                'description' => $this->caption($post),
                'access_token' => $account->access_token,
            ]);
        } elseif (count($photos = $this->photoUrls($post)) > 1) {
            // Owner, 25 Dec 2026: every photo of the post, not just the
            // first. Each photo is uploaded unpublished, then one feed post
            // carries them all (Facebook shows them as a photo grid).
            $params = ['message' => $this->caption($post), 'access_token' => $account->access_token];
            foreach (array_slice($photos, 0, self::MAX_PHOTOS) as $i => $url) {
                $upload = Http::timeout(30)->asForm()->post("{$base}/photos", [
                    'url' => $url,
                    'published' => 'false',
                    'access_token' => $account->access_token,
                ]);
                if ($upload->failed() || !$upload->json('id')) {
                    return ['success' => false, 'external_id' => null, 'error' => 'Photo ' . ($i + 1) . ': ' . $this->extractError($upload)];
                }
                $params["attached_media[{$i}]"] = json_encode(['media_fbid' => (string) $upload->json('id')]);
            }
            $response = Http::timeout(30)->asForm()->post("{$base}/feed", $params);
        } elseif ($photoUrl = $this->photoUrl($post)) {
            $response = Http::timeout(30)->asForm()->post("{$base}/photos", [
                'url' => $photoUrl,
                'caption' => $this->caption($post),
                'access_token' => $account->access_token,
            ]);
        } else {
            $response = Http::timeout(30)->asForm()->post("{$base}/feed", [
                'message' => $this->caption($post),
                'access_token' => $account->access_token,
            ]);
        }

        if ($response->failed()) {
            return ['success' => false, 'external_id' => null, 'error' => $this->extractError($response)];
        }

        $data = $response->json();

        return ['success' => true, 'external_id' => $data['post_id'] ?? $data['id'] ?? null, 'error' => null];
    }

    private function extractError($response): string
    {
        return $response->json('error.message') ?? ('HTTP ' . $response->status());
    }
}
