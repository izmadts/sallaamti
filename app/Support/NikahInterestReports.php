<?php

namespace App\Support;

use App\Models\NikahInterest;
use App\Models\NikahInterestReport;
use App\Models\NikahProfile;
use App\Notifications\NikahInterestDeclined;
use App\Notifications\NikahInterestReportNotice;

/**
 * Owner, 1 Jan 2027: a member marks a received interest as "requirements not
 * met". The interest is declined; 3 reports against a sender in 30 days = a
 * warning, 5 = sending paused for 7 days (the admin can lift it).
 */
class NikahInterestReports
{
    public const WARN_AT = 3;

    public const PAUSE_AT = 5;

    public const WINDOW_DAYS = 30;

    public const PAUSE_DAYS = 7;

    /** Returns ['already' => bool]. */
    public static function report(NikahInterest $interest, NikahProfile $reporter, ?string $note = null): array
    {
        abort_unless((int) $interest->receiver_profile_id === (int) $reporter->id, 403);

        $existing = NikahInterestReport::where('interest_id', $interest->id)->where('reporter_profile_id', $reporter->id)->first();
        if ($existing) {
            return ['already' => true];
        }

        $sender = $interest->sender;
        NikahInterestReport::create([
            'interest_id' => $interest->id,
            'reporter_profile_id' => $reporter->id,
            'sender_profile_id' => $interest->sender_profile_id,
            'reason' => 'requirements',
            'failed' => $sender ? NikahRequirements::failsFor($sender, $reporter) : [],
            'note' => filled($note) ? mb_substr(trim($note), 0, 500) : null,
        ]);

        if ($interest->status === 'pending') {
            $interest->update(['status' => 'declined', 'responded_at' => now()]);
            rescue(fn () => $sender?->user?->notify(new NikahInterestDeclined($interest)), null, true);
        }

        if ($sender) {
            self::applyThresholds($sender);
        }

        return ['already' => false];
    }

    public static function recentCount(int $senderProfileId): int
    {
        return NikahInterestReport::where('sender_profile_id', $senderProfileId)
            ->where('created_at', '>=', now()->subDays(self::WINDOW_DAYS))->count();
    }

    private static function applyThresholds(NikahProfile $sender): void
    {
        $count = self::recentCount($sender->id);
        $user = $sender->user;

        if ($count >= self::PAUSE_AT) {
            if (! $sender->interest_blocked_until || $sender->interest_blocked_until->isPast()) {
                $until = now()->addDays(self::PAUSE_DAYS);
                $sender->forceFill(['interest_blocked_until' => $until])->save();
                rescue(fn () => $user?->notify(new NikahInterestReportNotice('paused', $until->timezone('Asia/Karachi')->format('d M Y'))), null, true);
            }
        } elseif ($count === self::WARN_AT) {
            rescue(fn () => $user?->notify(new NikahInterestReportNotice('warning')), null, true);
        }
    }

    public static function unblock(NikahProfile $profile): void
    {
        $profile->forceFill(['interest_blocked_until' => null])->save();
    }
}
