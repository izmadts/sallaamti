<?php

namespace App\Services;

use App\Models\Challenge;
use App\Models\Course;
use App\Models\User;
use App\Models\VolunteerApplication;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who may apply to be a volunteer (levels plan, owner 5-6 Dec 2026):
 *  1. Level 5 or above;
 *  2. the 5 daily prayers challenge done (one tick a day, 40 days);
 *  3. the required Quran courses passed: "Tawheed" and "Quran: Do's &
 *     Don'ts" to start with, changeable in Admin > Settings.
 * Members who already applied (or were approved) before this are exempt.
 */
class VolunteerGate
{
    public const REQUIRED_LEVEL = 5;
    public const PRAYER_CHALLENGE = 'panch-waqt-namaz';
    public const SETTING = 'volunteer_required_courses';
    public const DEFAULT_COURSES = ['tawheed-quran-ki-roshni-mein', 'quran-ke-ahkam-kya-karein-kya-na-karein'];

    /** Course slugs from the admin setting; never set yet = the default two. */
    public static function requiredSlugs(): array
    {
        $raw = setting(self::SETTING);
        if ($raw === null) {
            return self::DEFAULT_COURSES;
        }

        return array_values(array_filter(array_map('trim', explode(',', (string) $raw))));
    }

    public static function requiredCourses(): Collection
    {
        $slugs = self::requiredSlugs();

        return Course::whereIn('slug', $slugs)->get()->sortBy(fn ($c) => array_search($c->slug, $slugs))->values();
    }

    /** Passed = the course marked complete, or an approved certificate for it. */
    public static function coursePassed(int $userId, int $courseId): bool
    {
        return DB::table('enrollments')->where('user_id', $userId)->where('course_id', $courseId)->whereNotNull('completed_at')->exists()
            || DB::table('certificates')->where('user_id', $userId)->where('course_id', $courseId)->where('status', 'approved')->exists();
    }

    public static function exempt(User $user): bool
    {
        return VolunteerApplication::where(function ($q) use ($user) {
            $q->where('user_id', $user->id);
            if ($user->email) {
                $q->orWhere('email', $user->email);
            }
        })->exists();
    }

    /**
     * The checklist for the volunteer page.
     *
     * @return array{ok: bool, exempt: bool, done: int, total: int, items: array}
     */
    public static function check(User $user, string $lang = 'ur'): array
    {
        $en = $lang === 'en';
        $items = [];

        $level = MemberJourney::for($user, $lang)['level']['number'] ?? 1;
        $items[] = [
            'key' => 'level',
            'label' => $en ? 'Reach Level ' . self::REQUIRED_LEVEL : 'لیول ' . self::REQUIRED_LEVEL . ' تک پہنچیں',
            'detail' => $en ? "You are at Level $level" : "آپ ابھی لیول $level پر ہیں",
            'done' => $level >= self::REQUIRED_LEVEL,
            'web' => route('journey.show'),
            'app' => '/journey',
        ];

        $challenge = Challenge::where('slug', self::PRAYER_CHALLENGE)->first();
        $days = $challenge ? (int) DB::table('challenge_participants')->where('challenge_id', $challenge->id)->where('user_id', $user->id)->value('days_done') : 0;
        $prayerDone = $challenge && DB::table('challenge_participants')->where('challenge_id', $challenge->id)->where('user_id', $user->id)->whereNotNull('completed_at')->exists();
        $target = $challenge?->target_days ?? 40;
        $items[] = [
            'key' => 'prayer',
            'label' => $en ? "5 daily prayers challenge ($target days)" : "پانچ وقت نماز کا چیلنج ($target دن)",
            'detail' => $en ? "$days of $target days" : "$target میں سے $days دن",
            'done' => $prayerDone,
            'web' => $challenge ? route('challenges.show', $challenge->slug) : route('challenges.index'),
            'app' => $challenge ? '/challenges/' . $challenge->slug : '/challenges',
        ];

        foreach (self::requiredCourses() as $course) {
            $title = $course->title;
            if (str_contains($title, ' · ')) { // "Urdu · English" titles
                [$ur, $enTitle] = explode(' · ', $title, 2);
                $title = $en ? $enTitle : $ur;
            }
            $items[] = [
                'key' => 'course_' . $course->slug,
                'label' => ($en ? 'Pass the course: ' : 'کورس پاس کریں: ') . $title,
                'detail' => $en ? 'All lessons and the final quiz' : 'تمام اسباق اور آخری کوئز',
                'done' => self::coursePassed($user->id, $course->id),
                'web' => route('courses.show', $course->slug),
                'app' => '/learning/course/' . $course->id,
            ];
        }

        $done = count(array_filter($items, fn ($i) => $i['done']));
        $exempt = self::exempt($user);

        return [
            'ok' => $exempt || $done === count($items),
            'exempt' => $exempt,
            'done' => $done,
            'total' => count($items),
            'items' => $items,
        ];
    }
}
