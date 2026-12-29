<?php

namespace App\Services\SocialPublishing;

use App\Models\CommunityPost;
use App\Models\SocialAccount;
use App\Models\SocialPostDispatch;
use App\Services\SocialPublishing\Concerns\FormatsPostContent;
use App\Services\SocialPublishing\Contracts\ResumableSocialPublisher;
use App\Services\SocialPublishing\Contracts\SocialPublisher;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

class InstagramPublisher implements SocialPublisher, ResumableSocialPublisher
{
    use FormatsPostContent;

    private const GRAPH_VERSION = 'v19.0';

    // Instagram allows at most 10 items in one carousel.
    private const CAROUSEL_MAX = 10;

    // Owner, 29 Dec 2026 (A4): the live queue worker runs every 5 minutes, so
    // "check again in a minute" really meant 5-10 minutes in "processing".
    // A photo is ready within seconds: wait here a little (asking every 5
    // seconds) and post it in the same run. Only a slow video still goes back
    // to the queue.
    private const WAIT_SECONDS = 45;

    private const WAIT_STEP = 5;

    // Instagram has no text-only post type and no separate login of its own —
    // the account here is a Business account whose posts are authenticated
    // with the linked Facebook Page's access token (see
    // SocialIntegrationController::callback(), which creates this row as a
    // side effect of connecting Facebook).
    //
    // Owner, 25 Dec 2026:
    // - A video that is still processing is no longer marked "failed" (it
    //   often published a minute later anyway). The container id is saved
    //   and the job checks it again, so neither that check nor an admin
    //   retry creates a second upload, which is what made duplicate posts.
    // - A post with several photos becomes a carousel (up to 10).
    public function publishDispatch(SocialPostDispatch $dispatch, SocialAccount $account): array
    {
        $token = $account->access_token;

        if ($dispatch->container_id) {
            $state = $this->waitWhileProcessing($dispatch->container_id, $token);

            if ($state['code'] === 'PUBLISHED') {
                return $this->ok($dispatch->external_post_id);
            }
            if ($state['code'] === 'IN_PROGRESS' || $state['code'] === null) {
                return $this->pending();
            }
            if ($state['code'] === 'ERROR') {
                $this->remember($dispatch, ['container_id' => null]);

                return $this->fail('Instagram could not process this media' . ($state['detail'] ? ': ' . $state['detail'] : '.'));
            }
            if ($state['code'] === 'EXPIRED') {
                // Unpublished containers expire after 24 hours: start again.
                $this->remember($dispatch, ['container_id' => null]);
            }
        }

        if (!$dispatch->container_id) {
            $created = $this->createContainer($dispatch->communityPost, $account);
            if (isset($created['error'])) {
                return $this->fail($created['error']);
            }
            $this->remember($dispatch, ['container_id' => $created['id']]);

            $state = $this->waitWhileProcessing($created['id'], $token);
            if ($state['code'] === 'ERROR') {
                $this->remember($dispatch, ['container_id' => null]);

                return $this->fail('Instagram could not process this media' . ($state['detail'] ? ': ' . $state['detail'] : '.'));
            }
            if ($state['code'] !== 'FINISHED') {
                return $this->pending();
            }
        }

        return $this->publishContainer($dispatch, $account);
    }

    // Kept for the SocialPublisher contract. The job uses publishDispatch().
    public function publish(CommunityPost $post, SocialAccount $account): array
    {
        $dispatch = new SocialPostDispatch(['platform' => 'instagram']);
        $dispatch->setRelation('communityPost', $post);

        return $this->publishDispatch($dispatch, $account);
    }

    private function publishContainer(SocialPostDispatch $dispatch, SocialAccount $account): array
    {
        $publish = Http::timeout(30)->asForm()->post($this->base($account) . '/media_publish', [
            'creation_id' => $dispatch->container_id,
            'access_token' => $account->access_token,
        ]);

        if ($publish->successful() && $publish->json('id')) {
            return $this->ok($publish->json('id'));
        }

        // The publish call can fail or time out after Instagram already
        // posted it: ask the container before calling it a failure.
        if ($this->containerState($dispatch->container_id, $account->access_token)['code'] === 'PUBLISHED') {
            return $this->ok(null);
        }

        return $this->fail($this->extractError($publish));
    }

    // ['id' => ...] or ['error' => ...]
    private function createContainer(CommunityPost $post, SocialAccount $account): array
    {
        $caption = $this->caption($post, 2200);
        $token = $account->access_token;

        if ($videoUrl = $this->videoUrl($post)) {
            return $this->postMedia($account, ['media_type' => 'REELS', 'video_url' => $videoUrl, 'caption' => $caption, 'access_token' => $token]);
        }

        $photos = array_slice($this->photoUrls($post), 0, self::CAROUSEL_MAX);

        if ($photos === []) {
            return ['error' => 'Instagram requires a photo or video — this post has neither.'];
        }

        if (count($photos) === 1) {
            return $this->postMedia($account, ['image_url' => $photos[0], 'caption' => $caption, 'access_token' => $token]);
        }

        $children = [];
        foreach ($photos as $url) {
            $child = $this->postMedia($account, ['image_url' => $url, 'is_carousel_item' => 'true', 'access_token' => $token]);
            if (isset($child['error'])) {
                return ['error' => 'Carousel photo: ' . $child['error']];
            }
            $children[] = $child['id'];
        }

        return $this->postMedia($account, [
            'media_type' => 'CAROUSEL',
            'children' => implode(',', $children),
            'caption' => $caption,
            'access_token' => $token,
        ]);
    }

    private function postMedia(SocialAccount $account, array $params): array
    {
        $response = Http::timeout(30)->asForm()->post($this->base($account) . '/media', $params);

        if ($response->failed() || !$response->json('id')) {
            return ['error' => $this->extractError($response)];
        }

        return ['id' => (string) $response->json('id')];
    }

    // The container's state once it leaves IN_PROGRESS, or IN_PROGRESS after WAIT_SECONDS.
    private function waitWhileProcessing(string $containerId, ?string $token): array
    {
        $state = $this->containerState($containerId, $token);
        for ($waited = 0; $state['code'] === 'IN_PROGRESS' && $waited < self::WAIT_SECONDS; $waited += self::WAIT_STEP) {
            Sleep::for(self::WAIT_STEP)->seconds();
            $state = $this->containerState($containerId, $token);
        }

        return $state;
    }

    // code: FINISHED | IN_PROGRESS | PUBLISHED | ERROR | EXPIRED | null (could not ask)
    private function containerState(string $containerId, ?string $token): array
    {
        try {
            $response = Http::timeout(15)->get('https://graph.facebook.com/' . self::GRAPH_VERSION . "/{$containerId}", [
                'fields' => 'status_code,status',
                'access_token' => $token,
            ]);
        } catch (\Throwable $e) {
            return ['code' => null, 'detail' => null];
        }

        return ['code' => $response->json('status_code'), 'detail' => $response->json('status')];
    }

    // Saved right away for a real dispatch; publish() without one keeps it in memory.
    private function remember(SocialPostDispatch $dispatch, array $attributes): void
    {
        $dispatch->forceFill($attributes);
        if ($dispatch->exists) {
            $dispatch->save();
        }
    }

    private function base(SocialAccount $account): string
    {
        return 'https://graph.facebook.com/' . self::GRAPH_VERSION . "/{$account->external_account_id}";
    }

    private function ok(?string $externalId): array
    {
        return ['success' => true, 'external_id' => $externalId, 'error' => null, 'pending' => false];
    }

    private function fail(string $error): array
    {
        return ['success' => false, 'external_id' => null, 'error' => $error, 'pending' => false];
    }

    private function pending(): array
    {
        return ['success' => false, 'external_id' => null, 'error' => 'Instagram is still processing the video; checking again in a few minutes.', 'pending' => true];
    }

    private function extractError($response): string
    {
        return $response->json('error.message') ?? ('HTTP ' . $response->status());
    }
}
