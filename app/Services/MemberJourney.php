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
 * donations, comments or likes. A level is a measure of activity, not of piety.
 */
class MemberJourney
{
    public const LEVELS = [
        1 => ['ur' => 'نیا مسافر', 'en' => 'New traveller', 'min' => 0],
        2 => ['ur' => 'قدم بہ قدم', 'en' => 'Step by step', 'min' => 50],
        3 => ['ur' => 'طالب', 'en' => 'Seeker', 'min' => 150],
        4 => ['ur' => 'ساتھی', 'en' => 'Companion', 'min' => 300],
        5 => ['ur' => 'مددگار', 'en' => 'Helper', 'min' => 500],
        6 => ['ur' => 'روشن قدم', 'en' => 'Bright step', 'min' => 800],
        7 => ['ur' => 'رہنما', 'en' => 'Guide', 'min' => 1200],
        8 => ['ur' => 'معمار', 'en' => 'Builder', 'min' => 1800],
        9 => ['ur' => 'سفیرِ سلامتی', 'en' => 'Sallaamti ambassador', 'min' => 2600],
        10 => ['ur' => 'ستارۂ سلامتی', 'en' => 'Sallaamti star', 'min' => 3600],
    ];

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
    public static function cachedFor(User $user): ?array
    {
        try {
            return \Illuminate\Support\Facades\Cache::remember("journey:{$user->id}", now()->addMinutes(5), fn () => self::for($user));
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    public static function levelFor(int $stars): array
    {
        $level = 1;
        foreach (self::LEVELS as $n => $l) {
            if ($stars >= $l['min']) {
                $level = $n;
            }
        }
        $next = self::LEVELS[$level + 1] ?? null;

        return [
            'number' => $level,
            'name_ur' => self::LEVELS[$level]['ur'],
            'name_en' => self::LEVELS[$level]['en'],
            'min' => self::LEVELS[$level]['min'],
            'next_number' => $next ? $level + 1 : null,
            'next_name_ur' => $next['ur'] ?? null,
            'next_min' => $next['min'] ?? null,
            'to_next' => $next ? max(0, $next['min'] - $stars) : 0,
        ];
    }

    public static function for(User $user): array
    {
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
        $duas = $count('dua_requests', fn ($q) => $q->where('user_id', $uid)->where('status', 'approved'));
        $profileComplete = $user->avatar && $user->phone && $user->email && $user->city;

        $challenges = Schema::hasTable('challenge_participants')
            ? DB::table('challenge_participants')->join('challenges', 'challenges.id', '=', 'challenge_participants.challenge_id')
                ->where('challenge_participants.user_id', $uid)
                ->get(['challenges.slug', 'challenges.title', 'challenges.is_worship', 'challenges.target_days', 'challenge_participants.days_done', 'challenge_participants.completed_at'])
            : collect();
        $nonWorshipDone = $challenges->where('is_worship', false)->whereNotNull('completed_at')->count();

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
            $badges[] = self::badge('challenge_' . $c->slug, $c->title, (bool) $c->completed_at, (int) $c->days_done, (int) $c->target_days, private: (bool) $c->is_worship);
        }
        if ($challenges->where('slug', 'rijal-al-fajr')->isEmpty()) {
            $badges[] = self::badge('challenge_rijal-al-fajr', 'رجال الفجر: 40 دن', false, 0, 40, private: true);
        }

        return [
            'stars' => $stars,
            'level' => self::levelFor($stars),
            'member_days' => $memberDays,
            'member_since' => $user->created_at?->toDateString(),
            'attendance' => ['days' => $attendanceDays, 'streak' => $attendanceStreak, 'today' => self::attendedOn($uid, $today)],
            'stars_breakdown' => array_values(array_filter($parts, fn ($p) => $p['stars'] > 0)),
            'modules' => $modules,
            'badges' => $badges,
            'badges_earned' => count(array_filter($badges, fn ($b) => $b['earned'])),
            'note_ur' => 'لیول آپ کی سیکھنے اور خدمت کی سرگرمی ہے، تقویٰ کا پیمانہ نہیں۔',
        ];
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
