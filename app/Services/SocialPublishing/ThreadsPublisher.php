<?php

namespace App\Services\SocialPublishing;

use App\Models\CommunityPost;
use App\Models\SocialAccount;
use App\Models\SocialPostDispatch;
use App\Services\SocialPublishing\Concerns\FormatsPostContent;
use App\Services\SocialPublishing\Contracts\ResumableSocialPublisher;
use App\Services\SocialPublishing\Contracts\SocialPublisher;
use Illuminate\Support\Facades\Http;

// Owner, 25 Dec 2026: "Threads posting theek ho". What changed:
// - The token goes as the access_token parameter on every call, the way the
//   Threads API documents it. The status check used to send it as a Bearer
//   header, got no status back, and so every photo/video post ended as
//   "processing did not finish in time".
// - Calls go to /me, so a mismatch between the stored account id and the
//   token's user can no longer break posting.
// - The long-lived token (60 days) is refreshed when it has under 10 days
//   left; before this it simply expired two months after connecting.
// - Same container resume as Instagram: a later check or an admin retry
//   continues with the saved container, never a second post.
class ThreadsPublisher implements SocialPublisher, ResumableSocialPublisher
{
    use FormatsPostContent;

    private const API_VERSION = 'v1.0';

    private const BASE = 'https://graph.threads.net/';

    public function publishDispatch(SocialPostDispatch $dispatch, SocialAccount $account): array
    {
        $this->refreshTokenIfNeeded($account);
        $token = $account->access_token;

        if ($dispatch->container_id) {
            $state = $this->containerState($dispatch->container_id, $token);

            if ($state['code'] === 'PUBLISHED') {
                return $this->ok($dispatch->external_post_id);
            }
            if ($state['code'] === 'IN_PROGRESS' || $state['code'] === null) {
                return $this->pending();
            }
            if ($state['code'] === 'ERROR') {
                $this->remember($dispatch, ['container_id' => null]);

                return $this->fail('Threads could not process this post' . ($state['detail'] ? ': ' . $state['detail'] : '.'));
            }
            if ($state['code'] === 'EXPIRED') {
                $this->remember($dispatch, ['container_id' => null]);
            }
        }

        if (!$dispatch->container_id) {
            $post = $dispatch->communityPost;
            $videoUrl = $this->videoUrl($post);
            $photoUrl = $this->photoUrl($post);

            $params = ['text' => $this->caption($post, 500), 'access_token' => $token];
            $params += match (true) {
                (bool) $videoUrl => ['media_type' => 'VIDEO', 'video_url' => $videoUrl],
                (bool) $photoUrl => ['media_type' => 'IMAGE', 'image_url' => $photoUrl],
                default => ['media_type' => 'TEXT'],
            };

            $create = Http::timeout(30)->asForm()->post($this->url('me/threads'), $params);
            if ($create->failed() || !$create->json('id')) {
                return $this->fail($this->extractError($create));
            }
            $this->remember($dispatch, ['container_id' => (string) $create->json('id')]);

            // A text post is ready at once; media needs Threads to fetch and
            // process it first.
            if ($videoUrl || $photoUrl) {
                $state = $this->containerState($dispatch->container_id, $token);
                if ($state['code'] === 'ERROR') {
                    $this->remember($dispatch, ['container_id' => null]);

                    return $this->fail('Threads could not process this post' . ($state['detail'] ? ': ' . $state['detail'] : '.'));
                }
                if ($state['code'] !== 'FINISHED') {
                    return $this->pending();
                }
            }
        }

        $publish = Http::timeout(30)->asForm()->post($this->url('me/threads_publish'), [
            'creation_id' => $dispatch->container_id,
            'access_token' => $token,
        ]);

        if ($publish->successful() && $publish->json('id')) {
            return $this->ok((string) $publish->json('id'));
        }

        if ($this->containerState($dispatch->container_id, $token)['code'] === 'PUBLISHED') {
            return $this->ok(null);
        }

        return $this->fail($this->extractError($publish));
    }

    // Kept for the SocialPublisher contract. The job uses publishDispatch().
    public function publish(CommunityPost $post, SocialAccount $account): array
    {
        $dispatch = new SocialPostDispatch(['platform' => 'threads']);
        $dispatch->setRelation('communityPost', $post);

        return $this->publishDispatch($dispatch, $account);
    }

    private function refreshTokenIfNeeded(SocialAccount $account): void
    {
        $expiresAt = $account->token_expires_at;
        if (!$expiresAt || $expiresAt->isPast() || $expiresAt->gt(now()->addDays(10))) {
            return;
        }

        try {
            $response = Http::timeout(15)->get(self::BASE . 'refresh_access_token', [
                'grant_type' => 'th_refresh_token',
                'access_token' => $account->access_token,
            ]);
            if ($response->successful() && $response->json('access_token')) {
                $account->update([
                    'access_token' => $response->json('access_token'),
                    'token_expires_at' => now()->addSeconds((int) $response->json('expires_in', 60 * 24 * 3600)),
                ]);
            }
        } catch (\Throwable $e) {
            // The old token still works until it expires; try again next post.
        }
    }

    // code: FINISHED | IN_PROGRESS | PUBLISHED | ERROR | EXPIRED | null (could not ask)
    private function containerState(string $containerId, ?string $token): array
    {
        try {
            $response = Http::timeout(15)->get($this->url($containerId), [
                'fields' => 'status,error_message',
                'access_token' => $token,
            ]);
        } catch (\Throwable $e) {
            return ['code' => null, 'detail' => null];
        }

        return ['code' => $response->json('status'), 'detail' => $response->json('error_message')];
    }

    private function remember(SocialPostDispatch $dispatch, array $attributes): void
    {
        $dispatch->forceFill($attributes);
        if ($dispatch->exists) {
            $dispatch->save();
        }
    }

    private function url(string $path): string
    {
        return self::BASE . self::API_VERSION . '/' . $path;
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
        return ['success' => false, 'external_id' => null, 'error' => 'Threads is still processing the media; checking again in a minute.', 'pending' => true];
    }

    private function extractError($response): string
    {
        return $response->json('error.message') ?? $response->json('error_message') ?? ('HTTP ' . $response->status());
    }
}
