<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\User;
use App\Notifications\CounselorLeadsLate;
use Illuminate\Console\Command;

// Owner, 29 Dec 2026: a lead is New for 24 hours, then Late. Every hour each
// counselor hears once about their New leads that crossed 24 hours in the
// last hour (created 24-25 hours ago, still New: nobody called).
class AlertLateLeads extends Command
{
    protected $signature = 'leads:late-alerts {--dry-run : Only list who would be told}';

    protected $description = 'Tell counselors about New leads that just passed 24 hours with no call';

    public function handle(): int
    {
        $to = Lead::lateCutoff();
        $from = $to->copy()->subHour();

        $leads = Lead::where('status', 'new')
            ->whereNotNull('assigned_to')
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->get(['id', 'name', 'assigned_to'])
            ->groupBy('assigned_to');

        $users = User::whereIn('id', $leads->keys())->where('is_active', true)->get();
        $sent = 0;
        foreach ($users as $user) {
            $mine = $leads[$user->id];
            $this->line("{$user->name}: {$mine->count()} late lead(s)");
            if ($this->option('dry-run')) {
                continue;
            }
            try {
                $user->notify(new CounselorLeadsLate($mine->count(), $mine->pluck('name')->filter()->values()->all()));
                $sent++;
            } catch (\Throwable $e) {
                \Log::error('CounselorLeadsLate failed for user ' . $user->id . ': ' . $e->getMessage());
            }
        }

        $this->info($this->option('dry-run') ? 'Dry run: nothing sent.' : "Told {$sent} counselor(s).");

        return self::SUCCESS;
    }
}
