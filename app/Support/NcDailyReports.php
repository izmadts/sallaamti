<?php

namespace App\Support;

use App\Models\NcDailyReport;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 1 Jan 2027: before going Offline a counselor sends the day's
 * report. The app fills the figures (from NcStats, same as the My work
 * card) and the counselor writes one line. Admin > NC Attendance shows it.
 *
 * Only NC app builds from FROM_BUILD are asked; older builds go Offline as
 * before, so nobody is stuck on a screen their app doesn't have.
 */
class NcDailyReports
{
    public const FROM_BUILD = 36;

    /** Figures shown in the report, same names and colours as the My work card. */
    private const KEYS = ['given', 'contacted', 'follow_up', 'registered', 'pending_profile', 'verified', 'called', 'whatsapped'];

    public static function newBuild(?\Illuminate\Http\Request $request = null): bool
    {
        return (int) ($request ?? request())->header('X-App-Build') >= self::FROM_BUILD;
    }

    public static function enabled(): bool
    {
        return once(fn () => rescue(fn () => Schema::hasTable('nc_daily_reports'), false, false));
    }

    /** Today's figures: [{key, label, icon, color, count}], plus minutes online. */
    public static function figures(User $user): array
    {
        $overview = NcStats::overview($user, NcStats::range('today'));
        $rows = collect($overview['period'])->whereIn('key', self::KEYS)
            ->map(fn ($m) => collect($m)->only(['key', 'label', 'icon', 'color', 'count'])->all())
            ->values()->all();

        $live = rescue(fn () => NcDaySummary::live($user), [], false);
        $rows[] = ['key' => 'active_minutes', 'label' => __('db.Minutes online'), 'icon' => '⏱️', 'color' => '#0f766e',
            'count' => (int) ($live['active_minutes'] ?? 0)];

        return $rows;
    }

    public static function today(User $user): ?NcDailyReport
    {
        if (! self::enabled()) {
            return null;
        }

        return NcDailyReport::where('user_id', $user->id)->whereDate('work_date', NcWork::today())->first();
    }

    /** Going Offline on a new build without today's report? */
    public static function missingBeforeOffline(User $user, ?\Illuminate\Http\Request $request = null): bool
    {
        return self::enabled() && self::newBuild($request) && ! self::today($user);
    }

    public static function submit(User $user, string $note): NcDailyReport
    {
        return NcDailyReport::updateOrCreate(
            ['user_id' => $user->id, 'work_date' => NcWork::today()],
            ['figures' => self::figures($user), 'note' => trim($note), 'submitted_at' => now()],
        );
    }

    public static function payload(User $user): array
    {
        $report = self::today($user);

        return [
            'date' => NcWork::today(),
            'submitted' => (bool) $report,
            'note' => $report?->note,
            'submitted_at' => $report?->submitted_at?->toIso8601String(),
            'figures' => $report?->figures ?: self::figures($user),
        ];
    }
}
