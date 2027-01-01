<?php

namespace App\Support;

use App\Models\NikahInterest;
use App\Models\NikahProfile;
use Illuminate\Support\Carbon;

/**
 * Owner, 1 Jan 2027: the checks before a member sends interest themselves
 * (app and website). Counselor / office proposals never come through here.
 *
 * 1. Sending paused by the admin / too many reports (interest_blocked_until).
 * 2. The receiver's requirements (NikahRequirements).
 * 3. At most N new interests a day (Admin > Settings, default 5, PKT day).
 */
class NikahInterestGate
{
    public const DEFAULT_DAILY_LIMIT = 5;

    public static function dailyLimit(): int
    {
        $n = (int) rescue(fn () => setting('nikah_interest_daily_limit'), 0, false);

        return $n > 0 ? $n : self::DEFAULT_DAILY_LIMIT;
    }

    /** Start of today in Pakistan, in the app's own timezone. */
    public static function todayStart(): Carbon
    {
        return now('Asia/Karachi')->startOfDay()->setTimezone(config('app.timezone'));
    }

    public static function sentToday(NikahProfile $sender): int
    {
        return NikahInterest::where('sender_profile_id', $sender->id)->where('created_at', '>=', self::todayStart())->count();
    }

    /**
     * null = may send. Otherwise ['status' => http, 'code' => ..., 'message' => ..., 'failed' => [...]].
     */
    public static function check(NikahProfile $sender, NikahProfile $receiver): ?array
    {
        // Sending again to the same person is not a new interest: no checks.
        if (NikahInterest::where('sender_profile_id', $sender->id)->where('receiver_profile_id', $receiver->id)->exists()) {
            return null;
        }

        if ($sender->interest_blocked_until && Carbon::parse($sender->interest_blocked_until)->isFuture()) {
            return [
                'status' => 403,
                'code' => 'interest_blocked',
                'message' => __('db.Sending interest is paused on your profile until :date because members reported unsuitable interests. Contact Sallaamti if you think this is a mistake.', [
                    'date' => Carbon::parse($sender->interest_blocked_until)->timezone('Asia/Karachi')->format('d M Y'),
                ]),
                'failed' => [],
            ];
        }

        $failed = NikahRequirements::blockingFor($sender, $receiver);
        if ($failed) {
            return [
                'status' => 409,
                'code' => 'requirements_not_met',
                'message' => __('db.This profile\'s requirements don\'t match yours (:list). You can send interest only to profiles whose requirements you meet.', [
                    'list' => implode(' / ', NikahRequirements::labels($failed)),
                ]),
                'failed' => $failed,
            ];
        }

        $limit = self::dailyLimit();
        if (self::sentToday($sender) >= $limit) {
            return [
                'status' => 429,
                'code' => 'daily_limit',
                'message' => __('db.You can send up to :n interests a day. Try again tomorrow.', ['n' => $limit]),
                'failed' => [],
            ];
        }

        return null;
    }
}
