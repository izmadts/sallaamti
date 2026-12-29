<?php

namespace App\Support;

use App\Models\Certificate;
use App\Models\Challenge;
use App\Models\ChallengeCheckin;
use App\Models\ChallengeParticipant;
use App\Models\CounselingBooking;
use App\Models\Course;
use App\Models\CourseFeePayment;
use App\Models\Enrollment;
use App\Models\Lead;
use App\Models\LibraryItem;
use App\Models\QuranAdmission;
use App\Models\QuranSubscription;

/**
 * Owner, 29 Dec 2026: every project's admin page opens with small number
 * cards, like Nikah has: how many joined, how many are new, how many
 * finished. One card = ['icon', 'label', 'value', 'hint', 'tone', 'url'].
 * Kept 5 minutes (server load); a broken count shows "—", never a 500.
 */
class ProjectStats
{
    public const PROJECTS = [
        'quran' => '📖 Quran Learning',
        'skills' => '💻 Digital Skills',
        'family' => '👨‍👩‍👧 Family Support',
        'challenges' => '🏆 Trends & Challenges',
        'library' => '📚 Library',
    ];

    public static function cards(string $project): array
    {
        if (! isset(self::PROJECTS[$project])) {
            return [];
        }

        return AdminBadges::remember('project_stats.' . $project, 300, fn () => rescue(fn () => match ($project) {
            'quran' => self::quran(),
            'skills' => self::skills(),
            'family' => self::family(),
            'challenges' => self::challenges(),
            'library' => self::library(),
        }, [], true));
    }

    private static function weekAgo(): \Illuminate\Support\Carbon
    {
        return now()->subDays(7);
    }

    private static function percent(int $part, int $whole): string
    {
        return $whole > 0 ? round($part * 100 / $whole) . '%' : '—';
    }

    private static function card(string $icon, string $label, $value, string $tone = 'gray', ?string $hint = null, ?string $url = null): array
    {
        return compact('icon', 'label', 'value', 'tone', 'hint', 'url');
    }

    // Courses of one track: joined, new, in progress, finished, certificates.
    private static function courseCards(string $track): array
    {
        $courses = Course::where('track', $track);
        $enrolled = Enrollment::whereHas('course', fn ($q) => $q->where('track', $track));
        $total = (clone $enrolled)->count();
        $done = (clone $enrolled)->whereNotNull('completed_at')->count();
        $people = (clone $enrolled)->distinct()->count('user_id');

        return [
            self::card('📘', 'Courses live', (clone $courses)->where('is_published', true)->count(), 'teal', 'of ' . (clone $courses)->count() . ' made', route('admin.courses.index', ['track' => $track])),
            self::card('👥', 'Members joined', $people, 'blue', $total . ' enrolments'),
            self::card('🆕', 'Joined this week', (clone $enrolled)->where('created_at', '>=', self::weekAgo())->count(), 'purple'),
            self::card('⏳', 'Still learning', $total - $done, 'amber'),
            self::card('✅', 'Completed', $done, 'green', self::percent($done, $total) . ' finish'),
            self::card('🎓', 'Certificates issued', Certificate::whereHas('course', fn ($q) => $q->where('track', $track))->where('status', 'approved')->count(), 'pink', null, route('admin.certificates.index')),
        ];
    }

    private static function quran(): array
    {
        $month = now()->format('Y-m');

        return array_merge(self::courseCards('quran'), [
            self::card('📋', 'Live class admissions', QuranAdmission::count(), 'teal', QuranAdmission::where('status', 'pending')->count() . ' waiting', route('admin.quran-admissions.index')),
            self::card('🧑‍🏫', 'Students in a class', QuranAdmission::where('status', 'assigned')->count(), 'green'),
            self::card('💵', 'Fees paid this month', QuranSubscription::where('month', $month)->where('payment_status', 'confirmed')->count(), 'blue', QuranSubscription::where('payment_status', 'submitted')->count() . ' to check'),
        ]);
    }

    private static function skills(): array
    {
        return array_merge(self::courseCards('skills'), [
            self::card('💳', 'Certificate fees to check', CourseFeePayment::where('status', 'submitted')->count(), 'amber', null, route('admin.course-fees.index')),
        ]);
    }

    private static function family(): array
    {
        $bookings = CounselingBooking::query();
        $total = (clone $bookings)->count();
        $done = (clone $bookings)->where('status', 'completed')->count();
        $rating = (clone $bookings)->whereNotNull('member_rating')->avg('member_rating');
        $leads = Lead::where('interest', 'family_counseling');

        return [
            self::card('📅', 'Sessions booked', $total, 'teal', null, route('admin.counseling-bookings.index')),
            self::card('🆕', 'Booked this week', (clone $bookings)->where('created_at', '>=', self::weekAgo())->count(), 'purple'),
            self::card('⏳', 'Waiting to confirm', (clone $bookings)->where('status', 'requested')->count(), 'amber'),
            self::card('📆', 'Coming up', (clone $bookings)->where('status', 'confirmed')->where('scheduled_at', '>=', now())->count(), 'blue'),
            self::card('✅', 'Completed', $done, 'green', self::percent($done, $total) . ' of all'),
            self::card('🚫', 'Cancelled / no-show', (clone $bookings)->whereIn('status', ['cancelled', 'no_show'])->count(), 'red'),
            self::card('⭐', 'Average rating', $rating ? number_format($rating, 1) . ' / 5' : '—', 'pink'),
            self::card('📞', 'Family leads', (clone $leads)->count(), 'gray', (clone $leads)->where('status', 'new')->count() . ' new', route('admin.leads.index', ['interest' => 'family_counseling'])),
        ];
    }

    private static function challenges(): array
    {
        $today = now()->toDateString();
        $joined = ChallengeParticipant::query();
        $total = (clone $joined)->count();
        $done = (clone $joined)->whereNotNull('completed_at')->count();

        return [
            self::card('🏆', 'Challenges running', Challenge::where('is_published', true)
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))->count(), 'teal', 'of ' . Challenge::count() . ' made', route('admin.challenges.index')),
            self::card('👥', 'Members joined', (clone $joined)->distinct()->count('user_id'), 'blue', $total . ' joins'),
            self::card('🆕', 'Joined this week', (clone $joined)->where('created_at', '>=', self::weekAgo())->count(), 'purple'),
            self::card('🔥', 'Checked in today', ChallengeCheckin::whereDate('day', $today)->distinct()->count('challenge_participant_id'), 'amber'),
            self::card('📈', 'Check-ins this week', ChallengeCheckin::where('day', '>=', now()->subDays(6)->toDateString())->count(), 'pink'),
            self::card('✅', 'Completed', $done, 'green', self::percent($done, $total) . ' finish'),
        ];
    }

    private static function library(): array
    {
        $items = LibraryItem::query();
        $top = (clone $items)->where('is_published', true)->orderByDesc('download_count')->first(['title', 'download_count']);

        return [
            self::card('📚', 'Published', (clone $items)->where('is_published', true)->count(), 'teal', 'of ' . (clone $items)->count() . ' added', route('admin.library.index')),
            self::card('🎧', 'Audio books', (clone $items)->whereNotNull('audio_path')->where('audio_path', '!=', '')->count(), 'purple'),
            self::card('👁️', 'Times opened', number_format((int) (clone $items)->sum('view_count')), 'blue'),
            self::card('⬇️', 'Downloads', number_format((int) (clone $items)->sum('download_count')), 'green'),
            self::card('🥇', 'Most downloaded', $top && $top->download_count ? (int) $top->download_count : '—', 'amber', $top?->title ? \Illuminate\Support\Str::limit($top->title, 28) : null),
        ];
    }
}
