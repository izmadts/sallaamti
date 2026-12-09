<?php

namespace App\Services;

use App\Models\Challenge;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «سلامتی کا سفر» (owner, 2 Dec 2026): levels, stars, member days, modules and
 * badges, computed from what the member really did on Sallaamti.
 * Rules (plan section 2 + 13): stars come from learning, khidmat and showing up;
 * worship itself earns a badge only (no stars, never public); no stars for
 * comments or likes. A level is a measure of activity, not of piety.
 * Owner, 5 Dec 2026 (levels plan): 100 levels in 10 coloured tiers, each tier
 * harder than the one before; confirmed donations earn 1 star per Rs 50 (the
 * amount itself is never shown to anyone else).
 */
class MemberJourney
{
    // Ten tiers of ten levels. 'step' = stars needed for each level inside the
    // tier, so every tier is harder than the one before (level 100 = 51,450).
    public const TIERS = [
        1 => ['ur' => 'مسافر', 'en' => 'Traveller', 'key' => 'emerald', 'color' => '#10b981', 'step' => 50],
        2 => ['ur' => 'طالب', 'en' => 'Seeker', 'key' => 'turquoise', 'color' => '#14b8a6', 'step' => 100],
        3 => ['ur' => 'ساتھی', 'en' => 'Companion', 'key' => 'blue', 'color' => '#3b82f6', 'step' => 200],
        4 => ['ur' => 'مددگار', 'en' => 'Helper', 'key' => 'purple', 'color' => '#8b5cf6', 'step' => 300],
        5 => ['ur' => 'روشن قدم', 'en' => 'Bright step', 'key' => 'silver', 'color' => '#cbd5e1', 'step' => 400],
        6 => ['ur' => 'رہنما', 'en' => 'Guide', 'key' => 'gold', 'color' => '#d4a017', 'step' => 500],
        7 => ['ur' => 'معمار', 'en' => 'Builder', 'key' => 'rose_gold', 'color' => '#e8a598', 'step' => 600],
        8 => ['ur' => 'سفیر', 'en' => 'Ambassador', 'key' => 'ruby', 'color' => '#e11d48', 'step' => 800],
        9 => ['ur' => 'ستارہ', 'en' => 'Star', 'key' => 'diamond', 'color' => '#7dd3fc', 'step' => 1000],
        10 => ['ur' => 'نورِ سلامتی', 'en' => 'Noor of Sallaamti', 'key' => 'noor', 'color' => '#fde68a', 'step' => 1200],
    ];

    public const MAX_LEVEL = 100;

    // Stars for donations: 1 star for every full Rs 50 of a confirmed donation.
    public const RUPEES_PER_STAR = 50;

    private static ?array $levels = null;

    /** @return array<int, array{min: int, tier: int}> level => minimum stars and tier */
    public static function levels(): array
    {
        if (self::$levels === null) {
            $min = 0;
            for ($n = 1; $n <= self::MAX_LEVEL; $n++) {
                $tier = intdiv($n - 1, 10) + 1;
                if ($n > 1) {
                    $min += self::TIERS[$tier]['step'];
                }
                self::$levels[$n] = ['min' => $min, 'tier' => $tier];
            }
        }

        return self::$levels;
    }

    public static function recordAttendance(User $user, string $source = 'app'): void
    {
        // Called from the app and web dashboards: a problem here (e.g. the
        // table not migrated yet on a fresh deploy) must never break them.
        try {
            DB::table('member_attendance_days')->insertOrIgnore([
                'user_id' => $user->id,
                'day' => Carbon::now(Challenge::TZ)->toDateString(),
                'source' => $source,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // For the web dashboard card: the same numbers, cached for 5 minutes per
    // member (about 15 queries otherwise on every dashboard view). The
    // journey page itself always computes fresh.
    public static function cachedFor(User $user, ?string $lang = null): ?array
    {
        $lang = self::lang($lang);
        try {
            return \Illuminate\Support\Facades\Cache::remember("journey:{$user->id}:{$lang}", now()->addMinutes(5), fn () => self::for($user, $lang));
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Keeps the highest level reached in users.journey_level, which the Wall,
     * comments and member lists show on the picture without working out the
     * whole journey for every author. It never goes down.
     */
    public static function rememberLevel(User $user, int $level): void
    {
        if ($level <= (int) $user->journey_level || ! self::hasLevelColumn()) {
            return;
        }
        $user->forceFill(['journey_level' => $level])->saveQuietly();
    }

    /** The level to show on a member's picture; 1 until it has been worked out. */
    public static function shownLevel(User $user): int
    {
        return max(1, min(self::MAX_LEVEL, (int) $user->journey_level));
    }

    /** journey:sync-levels sets this so a bulk run posts no level milestones. */
    public static bool $quiet = false;

    private static ?bool $levelColumn = null;

    private static function hasLevelColumn(): bool
    {
        return self::$levelColumn ??= Schema::hasColumn('users', 'journey_level');
    }

    public static function levelFor(int $stars): array
    {
        $levels = self::levels();
        $level = 1;
        foreach ($levels as $n => $l) {
            if ($stars >= $l['min']) {
                $level = $n;
            }
        }
        $tier = self::TIERS[$levels[$level]['tier']];
        $next = $levels[$level + 1] ?? null;
        $nextTier = $next ? self::TIERS[$next['tier']] : null;

        return [
            'number' => $level,
            'max' => self::MAX_LEVEL,
            'tier' => $levels[$level]['tier'],
            'tier_key' => $tier['key'],
            'tier_color' => $tier['color'],
            'name_ur' => $tier['ur'],
            'name_en' => $tier['en'],
            'min' => $levels[$level]['min'],
            'next_number' => $next ? $level + 1 : null,
            'next_name_ur' => $nextTier['ur'] ?? null,
            'next_name_en' => $nextTier['en'] ?? null,
            'next_min' => $next['min'] ?? null,
            'to_next' => $next ? max(0, $next['min'] - $stars) : 0,
        ];
    }

    // 'ur' or 'en'. Null = the request's language (the app sends X-Locale);
    // the website's Urdu journey page/card pass 'ur'.
    public static function lang(?string $lang = null): string
    {
        $lang ??= app()->getLocale();

        return $lang === 'ur' ? 'ur' : 'en';
    }

    public static function for(User $user, ?string $lang = null): array
    {
        $lang = self::lang($lang);
        $uid = $user->id;
        $today = Carbon::now(Challenge::TZ)->startOfDay();
        $memberDays = $user->created_at ? (int) $user->created_at->copy()->setTimezone(Challenge::TZ)->startOfDay()->diffInDays($today) + 1 : 1;

        $count = fn (string $table, callable $where) => Schema::hasTable($table) ? (int) $where(DB::table($table))->count() : 0;

        $attendanceDays = $count('member_attendance_days', fn ($q) => $q->where('user_id', $uid));
        $attendanceStreak = self::attendanceStreak($uid, $today);
        $fullWeeks = self::fullAttendanceWeeks($uid);
        $lessons = $count('lesson_progress', fn ($q) => $q->where('user_id', $uid)->whereNotNull('completed_at'));
        $coursesDone = $count('enrollments', fn ($q) => $q->where('user_id', $uid)->whereNotNull('completed_at'));
        $quizzesPassed = Schema::hasTable('quiz_attempts') ? (int) DB::table('quiz_attempts')->where('user_id', $uid)->where('passed', true)->distinct()->count('quiz_id') : 0;
        $nikah = Schema::hasTable('nikah_profiles') ? DB::table('nikah_profiles')->where('user_id', $uid)->first(['verification_status']) : null;
        $volunteer = $count('volunteer_applications', fn ($q) => $q->where('user_id', $uid)->where('status', 'approved')) > 0;
        // Automatic posts (milestones) earn no stars.
        $duas = $count('dua_requests', fn ($q) => $q->where('user_id', $uid)->where('status', 'approved')
            ->when(Schema::hasColumn('dua_requests', 'kind'), fn ($w) => $w->where('kind', '!=', 'milestone')));
        $profileComplete = $user->avatar && $user->phone && $user->email && $user->city;
        $donations = Schema::hasTable('donations')
            ? DB::table('donations')->where('user_id', $uid)->where('payment_status', 'confirmed')->pluck('amount')
            : collect();
        $donationStars = (int) $donations->sum(fn ($a) => intdiv((int) floor((float) $a), self::RUPEES_PER_STAR));

        $challenges = Schema::hasTable('challenge_participants')
            ? DB::table('challenge_participants')->join('challenges', 'challenges.id', '=', 'challenge_participants.challenge_id')
                ->where('challenge_participants.user_id', $uid)
                ->get(['challenges.slug', 'challenges.title', 'challenges.title_en', 'challenges.is_worship', 'challenges.target_days', 'challenge_participants.days_done', 'challenge_participants.completed_at'])
            : collect();
        $nonWorshipDone = $challenges->where('is_worship', false)->whereNotNull('completed_at')->count();

        $ref = Referrals::stars($user);

        $parts = [
            ['key' => 'attendance', 'label_ur' => 'روز کی حاضری', 'count' => $attendanceDays, 'stars' => $attendanceDays],
            ['key' => 'streak_weeks', 'label_ur' => 'پورے ہفتے کی حاضری', 'count' => $fullWeeks, 'stars' => $fullWeeks * 5],
            ['key' => 'lessons', 'label_ur' => 'مکمل اسباق', 'count' => $lessons, 'stars' => $lessons * 5],
            ['key' => 'courses', 'label_ur' => 'مکمل کورس', 'count' => $coursesDone, 'stars' => $coursesDone * 50],
            ['key' => 'quizzes', 'label_ur' => 'پاس کیے کوئز', 'count' => $quizzesPassed, 'stars' => $quizzesPassed * 10],
            ['key' => 'challenges', 'label_ur' => 'مکمل چیلنج (سیکھنا/خدمت)', 'count' => $nonWorshipDone, 'stars' => $nonWorshipDone * 30],
            ['key' => 'profile', 'label_ur' => 'مکمل پروفائل', 'count' => $profileComplete ? 1 : 0, 'stars' => $profileComplete ? 20 : 0],
            ['key' => 'nikah_verified', 'label_ur' => 'تصدیق شدہ نکاح پروفائل', 'count' => ($nikah?->verification_status === 'verified') ? 1 : 0, 'stars' => ($nikah?->verification_status === 'verified') ? 30 : 0],
            ['key' => 'volunteer', 'label_ur' => 'رضاکار (منظور شدہ)', 'count' => $volunteer ? 1 : 0, 'stars' => $volunteer ? 30 : 0],
            ['key' => 'wall_duas', 'label_ur' => 'وال پر دعائیں', 'count' => $duas, 'stars' => min(30, $duas * 3)],
            ['key' => 'daily_tasks', 'label_ur' => 'روز کے کام', 'count' => 0, 'stars' => DailyTasks::totalStars($uid)],
            ['key' => 'referrals', 'label_ur' => 'دوستوں کو سلامتی پر لانا', 'count' => $ref['friends'], 'stars' => $ref['referral']],
            ['key' => 'shares', 'label_ur' => 'شیئر کیے لنک کھولے گئے', 'count' => $ref['opens'], 'stars' => $ref['share']],
            ['key' => 'welcome', 'label_ur' => 'خوش آمدید (دوست کی دعوت)', 'count' => $ref['welcome'] ? 1 : 0, 'stars' => $ref['welcome']],
            ['key' => 'donations', 'label_ur' => 'صدقہ و عطیات', 'count' => $donations->count(), 'stars' => $donationStars],
            ['key' => 'membership', 'label_ur' => 'رکنیت کی سالگرہ', 'count' => $memberDays, 'stars' => ($memberDays >= 30 ? 10 : 0) + ($memberDays >= 100 ? 30 : 0) + ($memberDays >= 365 ? 100 : 0) + ($memberDays >= 1000 ? 300 : 0)],
        ];
        $stars = array_sum(array_column($parts, 'stars'));

        $modules = [
            ['key' => 'quran', 'label_ur' => 'قرآن کورس', 'joined' => self::enrolledIn($uid, 'quran'), 'route' => '/quran-hub'],
            ['key' => 'quran_live', 'label_ur' => 'لائیو کلاس', 'joined' => $count('quran_admissions', fn ($q) => $q->where('user_id', $uid)) > 0, 'route' => '/quran-live'],
            ['key' => 'nikah', 'label_ur' => 'نکاح پروفائل', 'joined' => (bool) $nikah, 'verified' => $nikah?->verification_status === 'verified', 'route' => '/nikah'],
            ['key' => 'skills', 'label_ur' => 'ڈیجیٹل اسکلز', 'joined' => self::enrolledIn($uid, 'skills'), 'route' => '/learning/track/skills'],
            ['key' => 'challenges', 'label_ur' => 'چیلنج', 'joined' => $challenges->isNotEmpty(), 'route' => '/challenges'],
            ['key' => 'volunteer', 'label_ur' => 'رضاکار', 'joined' => $volunteer, 'route' => '/volunteer'],
            ['key' => 'wall', 'label_ur' => 'سلامتی وال', 'joined' => $duas > 0, 'route' => '/wall'],
        ];

        $badges = [
            self::badge('member_30', '۳۰ دن رکن', $memberDays >= 30, min($memberDays, 30), 30),
            self::badge('member_100', '۱۰۰ دن رکن', $memberDays >= 100, min($memberDays, 100), 100),
            self::badge('member_365', 'ایک سال رکن', $memberDays >= 365, min($memberDays, 365), 365),
            self::badge('attendance_7', '۷ دن لگاتار حاضری', $fullWeeks > 0 || $attendanceStreak >= 7, min($attendanceStreak, 7), 7),
            self::badge('lessons_10', '۱۰ اسباق', $lessons >= 10, min($lessons, 10), 10),
            self::badge('course_1', 'پہلا کورس مکمل', $coursesDone >= 1, min($coursesDone, 1), 1),
            self::badge('quiz_3', 'کوئز ماہر', $quizzesPassed >= 3, min($quizzesPassed, 3), 3),
            self::badge('nikah_verified', 'تصدیق شدہ پروفائل', $nikah?->verification_status === 'verified', 0, 1),
            self::badge('volunteer', 'رضاکار', $volunteer, 0, 1),
        ];
        foreach ($challenges as $c) {
            $badges[] = self::badge('challenge_' . $c->slug, ($lang === 'en' && $c->title_en) ? $c->title_en : $c->title, (bool) $c->completed_at, (int) $c->days_done, (int) $c->target_days, private: (bool) $c->is_worship);
        }
        if ($challenges->where('slug', 'rijal-al-fajr')->isEmpty()) {
            $badges[] = self::badge('challenge_rijal-al-fajr', 'رجال الفجر: 40 دن', false, 0, 40, private: true);
        }

        // Every fifth level goes on the Wall once (automatic posts).
        if (! self::$quiet) {
            Badges::announceLevel($user, self::levelFor($stars)['number']);
        }
        self::rememberLevel($user, self::levelFor($stars)['number']);

        $journey = [
            'stars' => $stars,
            'level' => self::levelFor($stars),
            'member_days' => $memberDays,
            'member_since' => $user->created_at?->toDateString(),
            'attendance' => ['days' => $attendanceDays, 'streak' => $attendanceStreak, 'today' => self::attendedOn($uid, $today)],
            'stars_breakdown' => array_values(array_filter($parts, fn ($p) => $p['stars'] > 0)),
            'daily' => DailyTasks::todayFor($user, $lang),
            'tiers' => self::tierPath($stars),
            'referral' => Referrals::ready() ? [
                'code' => Referrals::codeFor($user),
                'link' => Referrals::link($user),
                'friends' => $ref['friends'],
                'opens' => $ref['opens'],
            ] : null,
            'modules' => $modules,
            'badges' => $badges,
            'badges_earned' => count(array_filter($badges, fn ($b) => $b['earned'])),
            'note_ur' => 'لیول آپ کی سیکھنے اور خدمت کی سرگرمی ہے، تقویٰ کا پیمانہ نہیں۔',
        ];

        return $lang === 'en' ? self::toEnglish($journey) : $journey;
    }

    // English app: the same keys (the app reads *_ur), English text in them.
    private const EN = [
        'روز کی حاضری' => 'Daily attendance',
        'پورے ہفتے کی حاضری' => 'Full weeks of attendance',
        'مکمل اسباق' => 'Lessons completed',
        'مکمل کورس' => 'Courses completed',
        'پاس کیے کوئز' => 'Quizzes passed',
        'مکمل چیلنج (سیکھنا/خدمت)' => 'Challenges completed (learning/service)',
        'مکمل پروفائل' => 'Complete profile',
        'تصدیق شدہ نکاح پروفائل' => 'Verified Nikah profile',
        'رضاکار (منظور شدہ)' => 'Volunteer (approved)',
        'وال پر دعائیں' => 'Duas on the Wall',
        'رکنیت کی سالگرہ' => 'Membership milestones',
        'صدقہ و عطیات' => 'Donations',
        'روز کے کام' => 'Daily tasks',
        'دوستوں کو سلامتی پر لانا' => 'Friends you brought to Sallaamti',
        'شیئر کیے لنک کھولے گئے' => 'People who opened your shared links',
        'خوش آمدید (دوست کی دعوت)' => 'Welcome (invited by a friend)',
        'قرآن کورس' => 'Quran courses',
        'لائیو کلاس' => 'Live classes',
        'نکاح پروفائل' => 'Nikah profile',
        'ڈیجیٹل اسکلز' => 'Digital skills',
        'چیلنج' => 'Challenges',
        'رضاکار' => 'Volunteer',
        'سلامتی وال' => 'Sallaamti Wall',
        '۳۰ دن رکن' => '30 days a member',
        '۱۰۰ دن رکن' => '100 days a member',
        'ایک سال رکن' => 'One year a member',
        '۷ دن لگاتار حاضری' => '7 days in a row',
        '۱۰ اسباق' => '10 lessons',
        'پہلا کورس مکمل' => 'First course completed',
        'کوئز ماہر' => 'Quiz master',
        'تصدیق شدہ پروفائل' => 'Verified profile',
        'رجال الفجر: 40 دن' => 'Rijal al-Fajr: 40 days',
        'لیول آپ کی سیکھنے اور خدمت کی سرگرمی ہے، تقویٰ کا پیمانہ نہیں۔' => 'Your level shows your learning and service on Sallaamti, not a measure of piety.',
    ];

    private static function toEnglish(array $j): array
    {
        $tr = fn (?string $s) => $s === null ? null : (self::EN[$s] ?? $s);
        $j['level']['name_ur'] = $j['level']['name_en'];
        $j['level']['next_name_ur'] = $j['level']['next_name_en'];
        foreach (['stars_breakdown', 'modules'] as $list) {
            $j[$list] = array_map(fn ($p) => ['label_ur' => $tr($p['label_ur'])] + $p, $j[$list]);
        }
        $j['badges'] = array_map(fn ($b) => ['title_ur' => $tr($b['title_ur'])] + $b, $j['badges']);
        $j['note_ur'] = $tr($j['note_ur']);

        return $j;
    }

    /** The 10 tiers in order: levels, stars to reach, reached or not. */
    private static function tierPath(int $stars): array
    {
        $levels = self::levels();
        $out = [];
        foreach (self::TIERS as $n => $t) {
            $from = ($n - 1) * 10 + 1;
            $to = $n * 10;
            $out[] = [
                'number' => $n, 'key' => $t['key'], 'color' => $t['color'],
                'name_ur' => $t['ur'], 'name_en' => $t['en'],
                'from' => $from, 'to' => $to,
                'min_stars' => $levels[$from]['min'],
                'reached' => $stars >= $levels[$from]['min'],
                'complete' => $to < self::MAX_LEVEL ? $stars >= $levels[$to + 1]['min'] : $stars >= $levels[$to]['min'],
            ];
        }

        return $out;
    }

    private static function badge(string $code, string $title, bool $earned, int $progress, int $target, bool $private = false): array
    {
        return ['code' => $code, 'title_ur' => $title, 'earned' => $earned, 'progress' => $progress, 'target' => $target, 'private' => $private];
    }

    private static function enrolledIn(int $uid, string $track): bool
    {
        if (! Schema::hasTable('enrollments') || ! Schema::hasColumn('courses', 'track')) {
            return false;
        }

        return DB::table('enrollments')->join('courses', 'courses.id', '=', 'enrollments.course_id')
            ->where('enrollments.user_id', $uid)->where('courses.track', $track)->exists();
    }

    private static function attendedOn(int $uid, Carbon $day): bool
    {
        return DB::table('member_attendance_days')->where('user_id', $uid)->whereDate('day', $day->toDateString())->exists();
    }

    private static function attendanceStreak(int $uid, Carbon $today): int
    {
        $days = DB::table('member_attendance_days')->where('user_id', $uid)->whereDate('day', '>=', $today->copy()->subDays(400)->toDateString())
            ->orderByDesc('day')->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->all();
        $set = array_flip($days);
        $cursor = $today->copy();
        if (! isset($set[$cursor->toDateString()])) {
            $cursor->subDay(); // today not opened yet: the streak still counts until tonight
        }
        $n = 0;
        while (isset($set[$cursor->toDateString()])) {
            $n++;
            $cursor->subDay();
        }

        return $n;
    }

    // Number of Monday–Sunday weeks in which the member showed up all 7 days.
    private static function fullAttendanceWeeks(int $uid): int
    {
        $days = DB::table('member_attendance_days')->where('user_id', $uid)->pluck('day');
        $weeks = [];
        foreach ($days as $d) {
            $c = Carbon::parse(substr((string) $d, 0, 10));
            $k = $c->isoFormat('GGGG-WW');
            $weeks[$k] = ($weeks[$k] ?? 0) + 1;
        }

        return count(array_filter($weeks, fn ($n) => $n >= 7));
    }
}
