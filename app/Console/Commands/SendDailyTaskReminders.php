<?php

namespace App\Console\Commands;

use App\Models\Challenge;
use App\Models\User;
use App\Notifications\DailyTasksReminder;
use App\Services\DailyTasks;
use App\Services\MemberJourney;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Daily task reminders (owner, 6 Dec 2026): each member is reminded at the
 * time of day they did their tasks last time (their first task on their
 * latest active day in the past week), if today's tasks are not all done.
 * Once a day at most; never in the quiet hours (11 pm to Fajr).
 * Runs every 15 minutes.
 */
class SendDailyTaskReminders extends Command
{
    protected $signature = 'journey:remind-daily-tasks';
    protected $description = "Remind members of today's tasks at the time they usually do them";

    public const WINDOW_MINUTES = 15;

    public function handle(): int
    {
        $now = Carbon::now(Challenge::TZ);
        $today = $now->toDateString();
        $from = $now->copy()->subDays(7)->toDateString();
        $sent = 0;

        // Latest active day before today for each member, and the time of
        // their first task that day.
        $last = DB::table('member_daily_tasks')
            ->where('day', '>=', $from)->where('day', '<', $today)
            ->groupBy('user_id')->selectRaw('user_id, max(day) as day')->get();

        foreach ($last as $row) {
            $first = DB::table('member_daily_tasks')->where('user_id', $row->user_id)->where('day', $row->day)->min('created_at');
            if (! $first) {
                continue;
            }
            $at = Carbon::parse($first)->setTimezone(Challenge::TZ);
            $target = $now->copy()->setTime($at->hour, $at->minute);
            // Due if that time fell inside this run's window.
            if ($target->gt($now) || $target->lte($now->copy()->subMinutes(self::WINDOW_MINUTES))) {
                continue;
            }
            $key = "daily-reminder:{$row->user_id}:{$today}";
            if (Cache::has($key)) {
                continue;
            }
            $doneToday = DB::table('member_daily_tasks')->where('user_id', $row->user_id)->where('day', $today)->distinct()->count('task');
            if ($doneToday >= count(DailyTasks::TASKS)) {
                continue;
            }
            $user = User::where('id', $row->user_id)->where('is_active', true)->first();
            if (! $user) {
                continue;
            }

            $j = MemberJourney::for($user, 'ur');
            $level = $j['level'];
            try {
                $user->notify(new DailyTasksReminder(
                    $doneToday,
                    count(DailyTasks::TASKS),
                    (int) ($j['daily']['streak'] ?? 0),
                    $level['to_next'] ?? null,
                    $level['next_number'] ?? null,
                ));
                Cache::put($key, 1, $now->copy()->endOfDay());
                $sent++;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $this->info("Reminders sent: $sent");

        return self::SUCCESS;
    }
}
