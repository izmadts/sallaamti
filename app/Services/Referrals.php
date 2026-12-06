<?php

namespace App\Services;

use App\Models\Challenge;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Referral and share stars (levels plan, owner decisions 13-14, 5 Dec 2026).
 *
 * Referral: a friend who joins through your link gives you
 *   10 when their account is verified,
 *   20 when they finish a first lesson or come on 3 days,
 *   30 when their Nikah profile is verified or they make a first donation.
 * At most 60 a friend (10 + 20 + 30); only 10 new friends a month count; a
 * friend with your own phone number never counts. The friend gets 10
 * welcome stars.
 *
 * Share: your shared links carry your code. Each new person who opens one
 * gives you 1 star, at most 5 a day. Pressing Share alone gives nothing.
 *
 * Stars are worked out from what really happened, every time the journey is
 * built, so nothing can be claimed twice.
 */
class Referrals
{
    public const COOKIE = 'sallaamti_ref';
    public const VISITOR_COOKIE = 'sallaamti_sv';
    public const FRIENDS_A_MONTH = 10;
    public const SHARE_STARS_A_DAY = 5;
    public const WELCOME_STARS = 10;
    public const APP_CODE_DAYS = 7; // app members may type an invite code in their first week

    public static function ready(): bool
    {
        return Schema::hasColumn('users', 'referral_code');
    }

    public static function codeFor(User $user): string
    {
        if (! $user->referral_code) {
            do {
                $code = strtoupper(Str::random(6));
            } while (User::where('referral_code', $code)->exists());
            $user->forceFill(['referral_code' => $code])->saveQuietly();
        }

        return $user->referral_code;
    }

    public static function link(User $user): string
    {
        return url('/r/' . self::codeFor($user));
    }

    /** Add ?ref=CODE to a link the member shares. */
    public static function tag(string $url, ?User $user): string
    {
        if (! $user || ! self::ready()) {
            return $url;
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . 'ref=' . self::codeFor($user);
    }

    public static function findByCode(?string $code): ?User
    {
        $code = strtoupper(trim((string) $code));

        return ($code !== '' && self::ready()) ? User::where('referral_code', $code)->first() : null;
    }

    /** A new account: link it to the member whose code brought them. */
    public static function attach(User $friend, ?string $code): bool
    {
        $referrer = self::findByCode($code);
        if (! $referrer || $referrer->id === $friend->id || $friend->referred_by) {
            return false;
        }
        $digits = fn ($p) => substr(preg_replace('/\D/', '', (string) $p), -10);
        if ($friend->phone && $referrer->phone && $digits($friend->phone) === $digits($referrer->phone)) {
            return false; // the same person with a second account
        }
        $friend->forceFill(['referred_by' => $referrer->id])->saveQuietly();

        return true;
    }

    /** Someone opened a shared link: 1 star for each new person. */
    public static function recordOpen(User $sharer, string $visitor, ?int $viewerId): void
    {
        if ($viewerId === $sharer->id || ! Schema::hasTable('share_opens')) {
            return;
        }
        DB::table('share_opens')->insertOrIgnore([
            'sharer_id' => $sharer->id, 'visitor' => substr($visitor, 0, 64),
            'day' => Carbon::now(Challenge::TZ)->toDateString(), 'created_at' => now(),
        ]);
    }

    /** @return array{referral: int, share: int, welcome: int, friends: int, opens: int} */
    public static function stars(User $user): array
    {
        $out = ['referral' => 0, 'share' => 0, 'welcome' => 0, 'friends' => 0, 'opens' => 0];
        if (! self::ready()) {
            return $out;
        }

        // Welcome stars for a verified member who came through a friend.
        if ($user->referred_by && $user->email_verified_at) {
            $out['welcome'] = self::WELCOME_STARS;
        }

        // Only the first 10 friends who joined in each month count.
        $friends = User::where('referred_by', $user->id)->where('is_active', true)->orderBy('created_at')->get(['id', 'created_at', 'email_verified_at']);
        $perMonth = [];
        $counted = [];
        foreach ($friends as $f) {
            $m = $f->created_at?->format('Y-m') ?? '';
            $perMonth[$m] = ($perMonth[$m] ?? 0) + 1;
            if ($perMonth[$m] <= self::FRIENDS_A_MONTH) {
                $counted[] = $f;
            }
        }
        $out['friends'] = count($counted);
        if ($counted) {
            $ids = array_map(fn ($f) => $f->id, $counted);
            $lessons = DB::table('lesson_progress')->whereIn('user_id', $ids)->whereNotNull('completed_at')->distinct()->pluck('user_id')->flip();
            $days = Schema::hasTable('member_attendance_days')
                ? DB::table('member_attendance_days')->whereIn('user_id', $ids)->groupBy('user_id')->selectRaw('user_id, count(*) as n')->pluck('n', 'user_id')
                : collect();
            $nikah = Schema::hasTable('nikah_profiles') ? DB::table('nikah_profiles')->whereIn('user_id', $ids)->where('verification_status', 'verified')->pluck('user_id')->flip() : collect();
            $donors = Schema::hasTable('donations') ? DB::table('donations')->whereIn('user_id', $ids)->where('payment_status', 'confirmed')->distinct()->pluck('user_id')->flip() : collect();
            foreach ($counted as $f) {
                if (! $f->email_verified_at) {
                    continue;
                }
                $out['referral'] += 10;
                if (isset($lessons[$f->id]) || (int) ($days[$f->id] ?? 0) >= 3) {
                    $out['referral'] += 20;
                }
                if (isset($nikah[$f->id]) || isset($donors[$f->id])) {
                    $out['referral'] += 30;
                }
            }
        }

        if (Schema::hasTable('share_opens')) {
            $byDay = DB::table('share_opens')->where('sharer_id', $user->id)->groupBy('day')->selectRaw('day, count(*) as n')->pluck('n');
            $out['opens'] = (int) $byDay->sum();
            $out['share'] = (int) $byDay->sum(fn ($n) => min(self::SHARE_STARS_A_DAY, (int) $n));
        }

        return $out;
    }
}
