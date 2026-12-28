<?php

namespace App\Console\Commands;

use App\Models\NcActivityEvent;
use App\Models\NcWorkProfile;
use App\Models\User;
use App\Support\NcDaySummary;
use App\Support\NcWork;
use Illuminate\Console\Command;

// Owner, 28 Dec 2026: one summary row per Nikah Counselor per day, at 23:30
// Pakistan time. A counselor gets a row on each of their work days, and on
// any other day they were Online. Run again for a day to refresh it (the
// admin's attendance change is kept).
class NcDailySummaryCommand extends Command
{
    protected $signature = 'nc:daily-summary {--date= : Pakistan date, YYYY-MM-DD (default: today)}';

    protected $description = 'Write each Nikah Counselor\'s attendance and activity summary for the day';

    public function handle(): int
    {
        $date = $this->option('date') ?: NcWork::today();
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $this->error('Use --date=YYYY-MM-DD');

            return self::FAILURE;
        }
        [$start, $end] = NcWork::dayBounds($date);
        $profiles = NcWorkProfile::get()->keyBy('user_id');
        $activeIds = NcActivityEvent::whereBetween('happened_at', [$start, $end])->distinct()->pluck('user_id')->flip();

        $done = 0;
        User::role(NcWork::ROLES)->where('is_active', true)->orderBy('id')->each(function (User $user) use ($date, $profiles, $activeIds, &$done) {
            if (! NcWork::isWorkDay($profiles[$user->id] ?? null, $date) && ! $activeIds->has($user->id)) {
                return;
            }
            NcDaySummary::store($user, $date);
            $done++;
        });

        $this->info("{$done} counselor summaries written for {$date}.");

        return self::SUCCESS;
    }
}
