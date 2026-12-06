<?php

namespace App\Services;

use App\Models\Challenge;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How the levels plan is doing (the plan's "Kaamyabi kaise napenge"): active
 * members, how many come back, posts and comments, notifications opened,
 * daily tasks finished and donors who give again. Worked out from tables
 * the site already keeps; a member counts as active on a day they opened
 * the app or the website dashboard (member_attendance_days).
 */
class EngagementStats
{
    public static function summary(): array
    {
        $today = Carbon::now(Challenge::TZ)->startOfDay();
        $d = fn (int $ago) => $today->copy()->subDays($ago)->toDateString();
        $att = Schema::hasTable('member_attendance_days');
        $active = fn (string $from, string $to) => $att
            ? (int) DB::table('member_attendance_days')->whereBetween('day', [$from, $to])->distinct()->count('user_id') : 0;

        $dauWeek = [];
        for ($i = 6; $i >= 0; $i--) {
            $dauWeek[$d($i)] = $active($d($i), $d($i));
        }

        return [
            'dau' => $dauWeek[$d(0)],
            'dau_week' => $dauWeek,
            'dau_avg_7' => round(array_sum($dauWeek) / 7, 1),
            'wau' => $active($d(6), $d(0)),
            'mau' => $active($d(29), $d(0)),
            'retention' => ['d1' => self::retention(1), 'd7' => self::retention(7), 'd30' => self::retention(30)],
            'posts_per_day' => round(DB::table('dua_requests')->where('status', 'approved')->where('created_at', '>=', now()->subDays(7))->count() / 7, 1),
            'comments_per_post' => self::commentsPerPost(),
            'notification_open_rate' => self::notificationOpenRate(),
            'daily_tasks_rate' => self::dailyTasksRate($d(1)),
            'repeat_donors' => self::repeatDonors(),
        ];
    }

    /**
     * Of the members who joined 1-60 days before (and long enough ago), the
     * share who came back exactly N days after joining.
     */
    private static function retention(int $n): ?array
    {
        if (! Schema::hasTable('member_attendance_days')) {
            return null;
        }
        $users = DB::table('users')->where('created_at', '>=', now()->subDays(60 + $n))->where('created_at', '<=', now()->subDays($n))->get(['id', 'created_at']);
        if ($users->isEmpty()) {
            return ['percent' => null, 'of' => 0];
        }
        $back = 0;
        foreach ($users->chunk(500) as $chunk) {
            $want = [];
            foreach ($chunk as $u) {
                $want[$u->id] = Carbon::parse($u->created_at)->setTimezone(Challenge::TZ)->addDays($n)->toDateString();
            }
            $rows = DB::table('member_attendance_days')->whereIn('user_id', array_keys($want))->whereIn('day', array_unique(array_values($want)))->get(['user_id', 'day']);
            foreach ($rows as $r) {
                if (($want[$r->user_id] ?? null) === substr((string) $r->day, 0, 10)) {
                    $back++;
                }
            }
        }

        return ['percent' => round(100 * $back / $users->count(), 1), 'of' => $users->count()];
    }

    private static function commentsPerPost(): ?float
    {
        $posts = DB::table('dua_requests')->where('status', 'approved')->where('created_at', '>=', now()->subDays(30))->pluck('id');
        if ($posts->isEmpty()) {
            return null;
        }
        $comments = DB::table('comments')->where('commentable_type', \App\Models\DuaRequest::class)->whereIn('commentable_id', $posts)->count();

        return round($comments / $posts->count(), 1);
    }

    /** Wall, follow and reaction notifications of the last 30 days that were opened. */
    private static function notificationOpenRate(): ?array
    {
        if (! Schema::hasTable('notifications')) {
            return null;
        }
        $q = DB::table('notifications')->where('created_at', '>=', now()->subDays(30));
        $total = (clone $q)->count();

        return ['percent' => $total ? round(100 * (clone $q)->whereNotNull('read_at')->count() / $total, 1) : null, 'of' => $total];
    }

    /** Of the members active yesterday, the share who finished every daily task. */
    private static function dailyTasksRate(string $day): ?array
    {
        if (! Schema::hasTable('member_daily_tasks') || ! Schema::hasTable('member_attendance_days')) {
            return null;
        }
        $active = DB::table('member_attendance_days')->where('day', $day)->distinct()->count('user_id');
        $all = DB::table('member_daily_tasks')->where('day', $day)->groupBy('user_id')
            ->havingRaw('count(distinct task) >= ?', [count(DailyTasks::TASKS)])->pluck('user_id')->count();

        return ['percent' => $active ? round(100 * $all / $active, 1) : null, 'of' => $active, 'done' => $all];
    }

    /** Donors this month who also gave last month. */
    private static function repeatDonors(): ?array
    {
        if (! Schema::hasTable('donations')) {
            return null;
        }
        $donors = fn (Carbon $m) => DB::table('donations')->where('payment_status', 'confirmed')->whereNotNull('user_id')
            ->whereBetween('created_at', [$m->copy()->startOfMonth(), $m->copy()->endOfMonth()])->distinct()->pluck('user_id');
        $now = $donors(now());
        $last = $donors(now()->subMonthNoOverflow());

        return ['this_month' => $now->count(), 'again' => $now->intersect($last)->count()];
    }
}
