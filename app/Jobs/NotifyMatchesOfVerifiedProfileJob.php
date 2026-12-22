<?php

namespace App\Jobs;

use App\Models\NikahProfile;
use App\Services\Matchmaking\NewProfileMatchNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

// Dispatched from NikahProfile's saved() hook the first time a profile turns
// verified (owner, 22 Dec 2026). Queued so the admin's "approve" click is not
// slowed down by the fan-out.
class NotifyMatchesOfVerifiedProfileJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $backoff = 60;

    public function __construct(private readonly int $profileId)
    {
    }

    public function handle(NewProfileMatchNotifier $notifier): void
    {
        $profile = NikahProfile::with('user')->find($this->profileId);
        // Still verified and still shown to members when the job runs.
        if (! $profile || $profile->verification_status !== 'verified' || ! $profile->is_active
            || $profile->suspended_at || ! in_array($profile->visibility, ['public', 'members_only'], true)) {
            return;
        }

        $notifier->notifyFor($profile);
    }
}
