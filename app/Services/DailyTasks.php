<?php

namespace App\Services;

use App\Models\Challenge;
use App\Models\Comment;
use App\Models\CommunityPost;
use App\Models\DailyContent;
use App\Models\DuaRequest;
use App\Models\LessonProgress;
use App\Models\QuizAttempt;
use App\Models\Reaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Daily tasks (levels plan, part 2, owner 5 Dec 2026). A few small tasks each
 * day, stars for each, a bonus when all are done, at most DAILY_CAP stars a
 * day. A day with every task done grows the streak; one missed day in a week
 * is forgiven (the weekly "streak save").
 */
class DailyTasks
{
    public const DAILY_CAP = 20;

    public const ALL_DONE_BONUS = 5;

    // key => [stars, Urdu label, English label, where to do it in the app]
    public const TASKS = [
        'read' => [2, 'آج کی آیت یا حدیث پڑھیں', "Read today's verse or hadith", '/journey'],
        'learn' => [5, 'ایک سبق مکمل کریں یا کوئز پاس کریں', 'Finish a lesson or pass a quiz', '/learning/track/quran'],
        'comment' => [2, 'کسی پوسٹ پر اچھا تبصرہ کریں', 'Leave a good comment on a post', '/wall'],
        // Key stays 'ameen' (stored rows, app builds); since 26 Dec 2026 any reaction counts.
        'ameen' => [1, 'کسی پوسٹ پر ری ایکٹ کریں (لائک، آمین…)', 'React to a post (Like, Ameen…)', '/wall'],
    ];

    /** Hooks: tasks are marked the moment the member does them. */
    public static function register(): void
    {
        LessonProgress::saved(function (LessonProgress $p) {
            if ($p->completed_at) {
                self::mark($p->user_id, 'learn');
            }
        });
        QuizAttempt::created(function (QuizAttempt $a) {
            if ($a->passed) {
                self::mark($a->user_id, 'learn');
            }
        });
        Comment::created(fn (Comment $c) => self::mark($c->user_id, 'comment'));
        // Any new reaction on a Wall post (member or admin post) counts since
        // 26 Dec 2026; before, only Ameen on a dua did.
        Reaction::saved(function (Reaction $r) {
            $onWall = in_array($r->reactable_type, [(new DuaRequest)->getMorphClass(), (new CommunityPost)->getMorphClass()], true);
            if ($onWall && ($r->wasRecentlyCreated || $r->wasChanged('type'))) {
                self::mark($r->user_id, 'ameen');
            }
        });
    }

    public static function today(): string
    {
        return Carbon::now(Challenge::TZ)->toDateString();
    }

    public static function mark(?int $userId, string $task): void
    {
        if (! $userId || ! isset(self::TASKS[$task])) {
            return;
        }
        // Never break the action that triggered it (a lesson, a comment ...).
        try {
            $added = DB::table('member_daily_tasks')->insertOrIgnore([
                'user_id' => $userId, 'day' => self::today(), 'task' => $task, 'created_at' => now(),
            ]);
            if ($added) {
                Cache::forget("journey:{$userId}:ur");
                Cache::forget("journey:{$userId}:en");
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @return array<string, array<int, string>> day => task keys */
    private static function doneByDay(int $userId): array
    {
        if (! Schema::hasTable('member_daily_tasks')) {
            return [];
        }
        $out = [];
        foreach (DB::table('member_daily_tasks')->where('user_id', $userId)->get(['day', 'task']) as $row) {
            $out[substr((string) $row->day, 0, 10)][] = $row->task;
        }

        return $out;
    }

    private static function starsForDay(array $tasks): int
    {
        $stars = 0;
        foreach (array_unique($tasks) as $t) {
            $stars += self::TASKS[$t][0] ?? 0;
        }
        if (self::isComplete($tasks)) {
            $stars += self::ALL_DONE_BONUS;
        }

        return min(self::DAILY_CAP, $stars);
    }

    private static function isComplete(array $tasks): bool
    {
        return count(array_intersect(array_keys(self::TASKS), $tasks)) === count(self::TASKS);
    }

    /** All stars ever earned from daily tasks. */
    public static function totalStars(int $userId): int
    {
        return array_sum(array_map(fn ($tasks) => self::starsForDay($tasks), self::doneByDay($userId)));
    }

    /**
     * Complete days in a row, ending today (or yesterday while today is still
     * open). One missed day in a Monday-Sunday week is forgiven; a second miss
     * in that week, or two misses in a row, ends the streak.
     *
     * @return array{days: int, save_used_this_week: bool}
     */
    public static function streak(int $userId, ?array $done = null): array
    {
        $done ??= self::doneByDay($userId);
        $cursor = Carbon::now(Challenge::TZ)->startOfDay();
        $thisWeek = $cursor->isoFormat('GGGG-WW');
        if (! self::isComplete($done[$cursor->toDateString()] ?? [])) {
            $cursor->subDay(); // today is not over yet
        }

        $days = 0;
        $savedWeeks = [];
        $missInARow = 0;
        for ($i = 0; $i < 800; $i++) {
            if (self::isComplete($done[$cursor->toDateString()] ?? [])) {
                $days++;
                $missInARow = 0;
            } else {
                $week = $cursor->isoFormat('GGGG-WW');
                if ($days === 0 || isset($savedWeeks[$week]) || $missInARow > 0) {
                    break;
                }
                $savedWeeks[$week] = true;
                $missInARow = 1;
            }
            $cursor->subDay();
        }

        return ['days' => $days, 'save_used_this_week' => isset($savedWeeks[$thisWeek])];
    }

    /** Today's card for the dashboard and journey screen. */
    public static function todayFor(User $user, string $lang): array
    {
        $done = self::doneByDay($user->id);
        $todayTasks = $done[self::today()] ?? [];
        $en = $lang === 'en';

        $tasks = [];
        foreach (self::TASKS as $key => [$stars, $ur, $enLabel, $route]) {
            $tasks[] = ['key' => $key, 'label_ur' => $en ? $enLabel : $ur, 'stars' => $stars, 'done' => in_array($key, $todayTasks, true), 'route' => $route];
        }

        $content = null;
        try {
            $c = Cache::remember('home.daily_content.'.now()->toDateString(), now()->endOfDay(), fn () => DailyContent::forToday());
            if ($c) {
                // Plain text (the admin editor stores HTML); English when the
                // English app asks and an English translation exists.
                $plain = fn ($t) => $t === null ? null : trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", (string) $t)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $useEn = $en && filled($c->translation_en ?? null);
                $content = [
                    'type' => $c->type,
                    'arabic_text' => $c->arabic_text,
                    'translation' => $plain($useEn ? $c->translation_en : $c->translation),
                    'reference' => $useEn && filled($c->reference_en ?? null) ? $c->reference_en : $c->reference,
                ];
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $streak = self::streak($user->id, $done);

        return [
            'date' => self::today(),
            'tasks' => $tasks,
            'done_count' => count(array_filter($tasks, fn ($t) => $t['done'])),
            'all_done' => self::isComplete($todayTasks),
            'bonus' => self::ALL_DONE_BONUS,
            'stars_today' => self::starsForDay($todayTasks),
            'cap' => self::DAILY_CAP,
            'streak' => $streak['days'],
            'streak_save_used_this_week' => $streak['save_used_this_week'],
            'content' => $content,
        ];
    }
}
