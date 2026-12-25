<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\NikahProfile;
use Illuminate\Support\Collection;

/**
 * "Sallaamti Score" (owner, 25 Dec 2026: "Score OK"): the order of Nikah Browse.
 *
 *   match with the viewer   up to 50
 *   Quran courses completed up to 20  (every course adds more, never capped flat, so
 *                                       each new Quran course on the site can lift it)
 *   profile complete         up to 15  (fields 7, photo 4, fee confirmed + verified 4)
 *   recently active          up to 15
 *   + a small daily shuffle  0..1.5      (per viewer and day, so equal profiles take turns
 *                                       at the top but the order holds while paging)
 *
 * Paying cannot buy a place: only learning, a complete profile and activity lift it.
 */
class NikahScore
{
    public const MATCH = 50;

    public const QURAN = 20;

    public const COMPLETE = 15;

    public const ACTIVE = 15;

    public const SHUFFLE = 1.5;

    /** Every published Quran course. New Quran courses (track = quran) count automatically. */
    public static function quranCourses(): Collection
    {
        return Course::where('track', 'quran')->where('is_published', true)->orderBy('id')->get(['id', 'title', 'slug']);
    }

    /**
     * user_id => ['done' => [titles], 'progress' => [[title, percent]], 'credit' => float].
     * Owner, 25 Dec 2026: "un courses ki percentage bhi dekhni hogi": a course
     * half done counts half (lessons completed / lessons), a completed course
     * (final test passed) counts 1.
     */
    public static function quranProgress(array $userIds): array
    {
        if (! $userIds) {
            return [];
        }
        $courses = static::quranCourses()->keyBy('id');
        if ($courses->isEmpty()) {
            return [];
        }
        $lessonCourse = Lesson::whereIn('course_id', $courses->keys())->pluck('course_id', 'id');
        $lessonTotals = $lessonCourse->countBy();

        $completedCourses = Enrollment::whereIn('user_id', $userIds)
            ->whereIn('course_id', $courses->keys())
            ->whereNotNull('completed_at')
            ->get(['user_id', 'course_id'])
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->pluck('course_id')->unique()->all());

        $lessonsDone = $lessonCourse->isEmpty() ? collect() : LessonProgress::whereIn('user_id', $userIds)
            ->whereIn('lesson_id', $lessonCourse->keys())
            ->whereNotNull('completed_at')
            ->get(['user_id', 'lesson_id'])
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->pluck('lesson_id')->unique()->map(fn ($l) => $lessonCourse[$l])->countBy());

        $out = [];
        foreach ($userIds as $uid) {
            $done = $completedCourses[$uid] ?? [];
            $perCourse = $lessonsDone[$uid] ?? collect();
            $row = ['done' => [], 'progress' => [], 'credit' => 0.0];
            foreach ($courses as $cid => $course) {
                if (in_array($cid, $done)) {
                    $row['done'][] = static::shortTitle($course->title);
                    $row['credit'] += 1;
                } elseif (($n = $perCourse[$cid] ?? 0) > 0 && ($t = $lessonTotals[$cid] ?? 0) > 0) {
                    $pct = (int) min(99, round($n / $t * 100));
                    $row['progress'][] = ['title' => static::shortTitle($course->title), 'percent' => $pct];
                    $row['credit'] += $pct / 100;
                }
            }
            $out[$uid] = $row;
        }

        return $out;
    }

    public static function shortTitle(string $title): string
    {
        // Course titles are "Urdu · English"; the card shows one language.
        $parts = array_map('trim', explode('·', $title, 2));
        if (count($parts) === 2) {
            return app()->getLocale() === 'ur' ? $parts[0] : $parts[1];
        }

        return $title;
    }

    /** Points for n courses' worth of progress: 4, 7.2, 9.8, ... always rising, never above QURAN. */
    public static function quranPoints(float $credit): float
    {
        return round(static::QURAN * (1 - 0.8 ** max(0, $credit)), 1);
    }

    public static function completePoints(NikahProfile $profile): float
    {
        $hasPhoto = (bool) ($profile->photo ?? null) || ($profile->relationLoaded('photos') && $profile->photos->isNotEmpty());
        $trusted = $profile->payment_status === 'confirmed' && $profile->verification_status === 'verified';

        return round(7 * $profile->completenessPercentage() / 100 + ($hasPhoto ? 4 : 0) + ($trusted ? 4 : 0), 1);
    }

    public static function activePoints(NikahProfile $profile): float
    {
        $at = $profile->last_active_at;
        if (! $at) {
            return 0;
        }
        $days = $at->diffInDays(now());

        return match (true) {
            $days < 1 => 15,
            $days < 7 => 10,
            $days < 30 => 5,
            default => 0,
        };
    }

    public static function shuffle(int $viewerId, int $profileId): float
    {
        $h = crc32($viewerId.'|'.now()->toDateString().'|'.$profileId);

        return round(($h % 1000) / 1000 * static::SHUFFLE, 2);
    }

    /**
     * Sets sallaamti_score, quran_courses_done (list) on every profile and returns them
     * best first. match_percentage must already be set (0 when the viewer has no profile).
     */
    public static function rank(Collection $profiles, int $viewerId): Collection
    {
        $progress = static::quranProgress($profiles->pluck('user_id')->filter()->unique()->values()->all());

        return $profiles->map(function (NikahProfile $p) use ($progress, $viewerId) {
            $q = $progress[$p->user_id] ?? ['done' => [], 'progress' => [], 'credit' => 0];
            $p->quran_courses_done = $q['done'];
            $p->quran_courses_progress = $q['progress'];
            $p->sallaamti_score = round(
                static::MATCH * (($p->match_percentage ?? 0) / 100)
                + static::quranPoints($q['credit'])
                + static::completePoints($p)
                + static::activePoints($p), 1);
            $p->rank_value = $p->sallaamti_score + static::shuffle($viewerId, $p->id);

            return $p;
        })->sortByDesc('rank_value')->values();
    }

    /**
     * The viewer's own score (without the match part, which depends on who is looking)
     * and what to do next, for the "raise your score" box on Browse (web + app).
     */
    public static function guideFor(NikahProfile $profile): array
    {
        $all = static::quranCourses();
        $q = static::quranProgress([$profile->user_id])[$profile->user_id] ?? ['done' => [], 'progress' => [], 'credit' => 0];
        $profile->loadMissing('photos');

        $quran = static::quranPoints($q['credit']);
        $complete = static::completePoints($profile);
        $active = static::activePoints($profile);
        $hasPhoto = (bool) ($profile->photo ?? null) || $profile->photos->isNotEmpty();

        $doneTitles = $q['done'];
        $pct = collect($q['progress'])->pluck('percent', 'title');
        $next = $all->reject(fn ($c) => in_array(static::shortTitle($c->title), $doneTitles))
            ->map(fn ($c) => [
                'id' => $c->id,
                'title' => static::shortTitle($c->title),
                'slug' => $c->slug,
                'url' => route('courses.show', $c->slug),
                'percent' => (int) ($pct[static::shortTitle($c->title)] ?? 0),
                'points' => round(static::quranPoints($q['credit'] + 1 - ($pct[static::shortTitle($c->title)] ?? 0) / 100) - $quran, 1),
            ])->sortByDesc('percent')->take(3)->values()->all();

        $tips = [];
        if ($next) {
            $tips[] = __('db.Complete a Quran course: your profile moves up in Browse and the course shows on your card.');
        }
        if ($profile->completenessPercentage() < 100) {
            $tips[] = __('db.Fill in every field of your Nikah profile.');
        }
        if (! $hasPhoto) {
            $tips[] = __('db.Add a photo (it stays hidden until you connect).');
        }
        if ($active < static::ACTIVE) {
            $tips[] = __('db.Open Sallaamti every day: active profiles show higher.');
        }

        return [
            'score' => round($quran + $complete + $active, 1),
            'max' => static::QURAN + static::COMPLETE + static::ACTIVE,
            'parts' => [
                ['key' => 'quran', 'label' => __('db.Quran courses'), 'points' => $quran, 'max' => static::QURAN, 'done' => count($doneTitles), 'total' => $all->count()],
                ['key' => 'complete', 'label' => __('db.Complete profile'), 'points' => $complete, 'max' => static::COMPLETE],
                ['key' => 'active', 'label' => __('db.Active on Sallaamti'), 'points' => $active, 'max' => static::ACTIVE],
            ],
            'match_note' => __('db.Match with the other person (up to 50 points) depends on their preferences.'),
            'courses_done' => $doneTitles,
            'courses_in_progress' => $q['progress'],
            'next_courses' => $next,
            'tips' => $tips,
        ];
    }
}
