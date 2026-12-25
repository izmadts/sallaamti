<?php

namespace App\Jobs;

use App\Models\SocialAccount;
use App\Models\SocialPostDispatch;
use App\Models\User;
use App\Notifications\SocialAccountNeedsReconnect;
use App\Services\SocialPublishing\FacebookPublisher;
use App\Services\SocialPublishing\InstagramPublisher;
use App\Services\SocialPublishing\ThreadsPublisher;
use App\Services\SocialPublishing\TiktokPublisher;
use App\Services\SocialPublishing\TwitterPublisher;
use App\Services\SocialPublishing\YoutubePublisher;
use App\Services\SocialPublishing\Contracts\ResumableSocialPublisher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PublishCommunityPostToSocialJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Owner, 25 Dec 2026: Instagram/Threads media can take minutes to
    // process. Each "still processing" check releases the job for a minute,
    // and every release counts as a try, so $tries is the number of checks
    // (about 20 minutes). Real errors (exceptions) still stop after 3.
    public int $tries = 20;
    public int $maxExceptions = 3;
    public int $backoff = 60;

    // A YouTube upload can take a few minutes. Must stay below the queue's
    // retry_after (config/queue.php), or a second worker would start the
    // same upload while the first is still running.
    public int $timeout = 300;

    private const PUBLISHERS = [
        'facebook' => FacebookPublisher::class,
        'instagram' => InstagramPublisher::class,
        'twitter' => TwitterPublisher::class,
        'youtube' => YoutubePublisher::class,
        'tiktok' => TiktokPublisher::class,
        'threads' => ThreadsPublisher::class,
    ];

    public function __construct(private readonly SocialPostDispatch $dispatch)
    {
    }

    public function handle(): void
    {
        // Never post twice: an admin retry, or a second copy of this job,
        // finds the dispatch already sent and stops here.
        $this->dispatch->refresh();
        if ($this->dispatch->status === 'sent') {
            return;
        }

        $this->dispatch->increment('attempts');

        $account = $this->dispatch->socialAccount;
        $publisherClass = self::PUBLISHERS[$this->dispatch->platform] ?? null;

        if (!$account || !$publisherClass) {
            $this->dispatch->update(['status' => 'failed', 'error_message' => 'No connected account for this platform.']);
            return;
        }

        // Deliberately not caught here — a network blip, rate limit, or
        // transient 5xx from the platform's API needs to propagate so
        // Laravel's $tries/$backoff actually retry it. Catching everything
        // on the first attempt (the previous behavior) made that retry
        // config dead code and treated transient and permanent failures
        // identically. failed() below marks the dispatch once retries are
        // truly exhausted.
        $publisher = app($publisherClass);
        $result = $publisher instanceof ResumableSocialPublisher
            ? $publisher->publishDispatch($this->dispatch, $account)
            : $publisher->publish($this->dispatch->communityPost, $account);

        if (!empty($result['pending'])) {
            if ($this->attempts() >= $this->tries) {
                $this->dispatch->update(['status' => 'failed', 'error_message' => ucfirst($this->dispatch->platform) . ' was still processing after about 20 minutes. Check the account: it may have posted. Retry continues with the same upload, so it will not post twice.']);

                return;
            }
            // Stays "queued" (not failed) while the platform processes it.
            $this->dispatch->update(['status' => 'queued', 'error_message' => $result['error']]);
            $this->release(60);

            return;
        }

        if ($result['success']) {
            $this->dispatch->update([
                'status' => 'sent',
                'external_post_id' => $result['external_id'] ?? $this->dispatch->external_post_id,
                'error_message' => null,
                'sent_at' => now(),
            ]);
            if ($account->last_error) {
                $account->update(['last_error' => null]);
            }
        } else {
            // A structured failure the publisher itself reported (bad
            // content, rejected media, expired token) — retrying the same
            // request won't change the outcome, so this is terminal
            // immediately rather than burning through $tries.
            \Log::error("PublishCommunityPostToSocialJob: {$this->dispatch->platform} publish failed — {$result['error']}");
            $this->dispatch->update(['status' => 'failed', 'error_message' => $result['error']]);
            $this->handleAccountFailure($account, $result['error']);
        }
    }

    // Called once by the queue worker after $tries genuine exceptions (or
    // any other failure mode Laravel itself detects, e.g. a timeout) —
    // without this, a dispatch that fails this way was left at whatever
    // status it already had ('queued'), invisible to the admin retry UI.
    public function failed(\Throwable $e): void
    {
        \Log::error("PublishCommunityPostToSocialJob: {$this->dispatch->platform} publish failed permanently — " . $e->getMessage());
        $this->dispatch->update(['status' => 'failed', 'error_message' => $e->getMessage()]);
        $this->handleAccountFailure($this->dispatch->socialAccount, $e->getMessage());
    }

    // Before this, a dead token (expired, revoked, reconnected elsewhere)
    // just failed every single post to that platform silently, forever —
    // social_accounts.status stayed 'connected' the whole time (nothing
    // ever wrote it to anything else), so CommunityPostPublisher kept
    // queuing new doomed dispatches post after post, and the admin
    // integrations page kept claiming the connection was fine. This is
    // the actual write-path for the 'expired' status value the schema
    // already had room for from the start.
    //
    // Deliberately only flips status (and so stops future dispatches —
    // see SocialAccount::active()/CommunityPostPublisher) on an
    // auth-shaped failure. A single post's content/media getting rejected
    // is that post's problem, not the account's — disconnecting the whole
    // platform over one bad image would stop every future post for no
    // reason. Always records last_error either way, for the admin to see.
    private function handleAccountFailure(?SocialAccount $account, string $error): void
    {
        if (!$account || !$this->looksLikeAuthFailure($error)) {
            $account?->update(['last_error' => $error]);
            return;
        }

        $wasConnected = $account->status === 'connected';
        $account->update(['last_error' => $error, 'status' => 'expired']);

        // Only the transition, not every single failed post after it —
        // otherwise one dead token would email every admin on every post
        // attempt until someone reconnects it.
        if ($wasConnected) {
            User::role('admin')->get()->each(
                fn (User $admin) => $admin->notify(new SocialAccountNeedsReconnect($account, $error))
            );
        }
    }

    private function looksLikeAuthFailure(string $error): bool
    {
        $error = strtolower($error);

        foreach (['access token', 'oauth', 'expired', 'invalid token', 'unauthorized', 'session has expired'] as $needle) {
            if (str_contains($error, $needle)) {
                return true;
            }
        }

        return false;
    }
}
