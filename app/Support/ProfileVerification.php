<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\MatchmakingTimelineEvent;
use App\Models\NikahProfile;
use App\Models\User;
use App\Notifications\NikahProfileRejected;
use App\Notifications\NikahProfileVerified;
use Illuminate\Support\Facades\Log;

/**
 * Approve or reject a Nikah profile. One place for admin (Admin > Verifications)
 * and customer service (CSR, from the matchmaker dashboard; owner 25 Dec 2026,
 * audit point CS2 option b). Payment confirmation stays with admin.
 */
class ProfileVerification
{
    /** Profiles customer service still has to look at, newest payment first. */
    public static function queue()
    {
        return NikahProfile::query()
            ->with('user:id,name,phone,email,gender')
            ->whereIn('payment_status', ['submitted', 'confirmed'])
            ->whereNotIn('verification_status', ['verified', 'rejected'])
            ->orderByRaw("CASE WHEN payment_status = 'confirmed' THEN 0 ELSE 1 END")
            ->latest('payment_submitted_at');
    }

    public static function approve(NikahProfile $profile, ?User $by = null): void
    {
        abort_unless($profile->payment_status === 'confirmed', 403, 'Payment must be confirmed first.');

        $profile->update(['verification_status' => 'verified', 'rejection_reason' => null, 'matchmaking_opt_in_at' => now()]);

        try {
            $profile->user->notify(new NikahProfileVerified());
        } catch (\Throwable $e) {
            Log::error('NikahProfileVerified notification failed: ' . $e->getMessage());
        }

        self::log($profile, 'profile_verified', 'Profile verified' . ($by ? ' by ' . $by->name : '') . '.');
    }

    public static function reject(NikahProfile $profile, string $reason, ?User $by = null): void
    {
        $profile->update(['verification_status' => 'rejected', 'rejection_reason' => $reason, 'matchmaking_opt_in_at' => null]);

        try {
            $profile->user->notify(new NikahProfileRejected($reason));
        } catch (\Throwable $e) {
            Log::error('NikahProfileRejected notification failed: ' . $e->getMessage());
        }

        self::log($profile, 'profile_rejected', 'Profile rejected' . ($by ? ' by ' . $by->name : '') . ': ' . $reason);
    }

    private static function log(NikahProfile $profile, string $type, string $text): void
    {
        $lead = Lead::where('nikah_profile_id', $profile->id)->first();
        if ($lead) {
            rescue(fn () => MatchmakingTimelineEvent::log($lead, $profile, $type, $text), null, false);
        }
    }
}
