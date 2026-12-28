<?php

namespace App\Console\Commands;

use App\Models\NcActivityEvent;
use App\Support\NcWork;
use Illuminate\Console\Command;

// Raw counselor activity is kept for nc_activity_retention_days (30 by
// default); the daily summaries stay.
class NcPruneActivity extends Command
{
    protected $signature = 'nc:prune-activity {--days= : Keep this many days (default: the setting, 30)}';

    protected $description = 'Delete Nikah Counselor activity events older than the retention period';

    public function handle(): int
    {
        $days = max(1, (int) ($this->option('days') ?: NcWork::int('nc_activity_retention_days')));
        $total = 0;
        do {
            $n = NcActivityEvent::where('happened_at', '<', now()->subDays($days))->limit(5000)->delete();
            $total += $n;
        } while ($n > 0);

        $this->info("{$total} activity events older than {$days} days deleted.");

        return self::SUCCESS;
    }
}
