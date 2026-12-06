<?php

namespace App\Services;

use App\Models\Donation;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\BadgeAwarded;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Badges after Level 100 (levels plan, owner 5 Dec 2026):
 *  - given by the Sallaamti administration (Admin > Badges), shown at the top
 *    of the profile "from the Sallaamti administration";
 *  - the donor's antique badges, for donations after Level 100. The amount is
 *    never shown, in the badge, the notification or the Wall.
 * Also the automatic Wall posts (milestones): a finished course, every fifth
 * level, a badge. A member can turn these off; they are posted only for a
 * profile that everyone may see.
 */
class Badges
{
    public const ADMIN = [
        'khadim' => ['خادمِ سلامتی', 'Khadim-e-Sallaamti'],
        'ustad' => ['استاد', 'Ustad'],
        'safeer' => ['سفیرِ خاص', 'Safeer-e-Khaas'],
    ];

    // code => [Urdu, English, rupees given after Level 100]
    public const DONOR = [
        'dirham' => ['چاندی کا سکہ (درہم)', 'Silver coin (Dirham)', 250000],
        'dinar' => ['سونے کا دینار', 'Gold dinar', 500000],
        'mushaf' => ['قدیم مصحف', 'Antique Mushaf', 1000000],
        'mehrab' => ['محرابِ سلامتی', 'Mehrab of Sallaamti', 2500000],
        'taj' => ['تاجِ سلامتی', 'Crown of Sallaamti', 5000000],
    ];

    public static function ready(): bool
    {
        return Schema::hasTable('member_badges');
    }

    public static function register(): void
    {
        // A confirmed donation may earn an antique badge.
        Donation::saved(function (Donation $d) {
            $justConfirmed = $d->payment_status === 'confirmed' && ($d->wasRecentlyCreated || $d->wasChanged('payment_status'));
            if ($d->user_id && $justConfirmed) {
                try {
                    if ($u = User::find($d->user_id)) {
                        self::checkDonor($u);
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });

        // A finished course goes on the Wall.
        Enrollment::saved(function (Enrollment $e) {
            if ($e->completed_at && $e->wasChanged('completed_at') && $e->getOriginal('completed_at') === null) {
                $course = $e->course;
                $user = User::find($e->user_id);
                if ($course && $user) {
                    $title = str_contains($course->title, ' · ') ? explode(' · ', $course->title, 2)[0] : $course->title;
                    $enTitle = str_contains($course->title, ' · ') ? explode(' · ', $course->title, 2)[1] : $course->title;
                    self::milestone($user, "{$user->name} نے «{$title}» کورس مکمل کیا۔ ماشاءاللہ!", "{$user->name} finished the course «{$enTitle}». MashaAllah!");
                }
            }
        });
    }

    public static function award(User $user, string $code, string $titleUr, string $titleEn, ?string $reason, string $date, ?User $by, string $kind = 'admin'): void
    {
        DB::table('member_badges')->insert([
            'user_id' => $user->id, 'kind' => $kind, 'code' => $code, 'title_ur' => $titleUr, 'title_en' => $titleEn,
            'reason' => $reason, 'awarded_on' => $date, 'awarded_by' => $by?->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            $user->notify(new BadgeAwarded($titleUr, $titleEn, $kind));
        } catch (\Throwable $e) {
            report($e);
        }
        $kind === 'admin'
            ? self::milestone($user, "{$user->name} کو سلامتی کی انتظامیہ کی طرف سے «{$titleUr}» کا اعزاز ملا۔ مبارک ہو!", "{$user->name} received the «{$titleEn}» badge from the Sallaamti administration. Mubarak!")
            : self::milestone($user, "{$user->name} کو «{$titleUr}» کا اعزاز ملا۔ جزاک اللہ خیراً!", "{$user->name} earned the «{$titleEn}» badge. JazakAllah Khair!");
    }

    /** Rupees given beyond what was needed to reach Level 100. */
    public static function donationAfterLevel100(User $user): int
    {
        $j = MemberJourney::for($user, 'ur');
        if (($j['level']['number'] ?? 0) < 100) {
            return 0;
        }
        $donationStars = (int) (collect($j['stars_breakdown'])->firstWhere('key', 'donations')['stars'] ?? 0);
        $l100 = MemberJourney::levels()[100]['min'];
        $gapStars = max(0, $l100 - ($j['stars'] - $donationStars));
        $rupees = (int) DB::table('donations')->where('user_id', $user->id)->where('payment_status', 'confirmed')->sum('amount');

        return max(0, $rupees - $gapStars * MemberJourney::RUPEES_PER_STAR);
    }

    /** Give any antique badge the member has now reached. */
    public static function checkDonor(User $user): void
    {
        if (! self::ready()) {
            return;
        }
        $extra = self::donationAfterLevel100($user);
        $have = DB::table('member_badges')->where('user_id', $user->id)->where('kind', 'donor')->pluck('code')->all();
        foreach (self::DONOR as $code => [$ur, $en, $rupees]) {
            if ($extra >= $rupees && ! in_array($code, $have, true)) {
                self::award($user, $code, $ur, $en, null, now()->toDateString(), null, 'donor');
            }
        }
    }

    /** @return array{admin: array, donor: array} */
    public static function forUser(User $user, string $lang = 'ur'): array
    {
        if (! self::ready()) {
            return ['admin' => [], 'donor' => []];
        }
        $rows = DB::table('member_badges')->where('user_id', $user->id)->orderBy('awarded_on')->get();
        $map = fn ($b) => ['code' => $b->code, 'title' => $lang === 'en' ? $b->title_en : $b->title_ur, 'awarded_on' => substr((string) $b->awarded_on, 0, 10), 'reason' => $b->reason];

        return [
            'admin' => $rows->where('kind', 'admin')->map($map)->values()->all(),
            'donor' => $rows->where('kind', 'donor')->map(fn ($b) => array_diff_key($map($b), ['reason' => 1]))->values()->all(),
        ];
    }

    /** An automatic Wall post, if the member allows it and anyone may see their profile. */
    public static function milestone(User $user, string $body, ?string $bodyEn = null): void
    {
        try {
            if (! ($user->share_milestones ?? true) || MemberSocial::privacy($user)['profile_visibility'] !== 'everyone' || ! Schema::hasColumn('dua_requests', 'kind')) {
                return;
            }
            // Both languages in one post: Urdu, then English.
            \App\Models\DuaRequest::create(['user_id' => $user->id, 'kind' => 'milestone', 'body' => $bodyEn ? "$body\n$bodyEn" : $body, 'is_anonymous' => false, 'status' => 'approved']);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Every fifth level goes on the Wall once. Called when the journey is built. */
    public static function announceLevel(User $user, int $level): void
    {
        if (! Schema::hasColumn('users', 'announced_level')) {
            return;
        }
        $last = $user->announced_level;
        if ($last === null) {
            // First time: remember where the member is, announce nothing old.
            $user->forceFill(['announced_level' => $level])->saveQuietly();

            return;
        }
        if (intdiv($level, 5) > intdiv((int) $last, 5)) {
            $user->forceFill(['announced_level' => $level])->saveQuietly();
            self::milestone($user, "{$user->name} لیول {$level} پر پہنچ گئے۔ ماشاءاللہ!", "{$user->name} reached Level {$level}. MashaAllah!");
        }
    }
}
