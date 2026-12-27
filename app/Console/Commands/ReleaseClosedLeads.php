<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Support\LeadGuard;
use Illuminate\Console\Command;

// Owner, 27 Dec 2026: closed leads leave the counselor's list. New closes do
// this by themselves (Lead::saving); this frees the ones closed before.
class ReleaseClosedLeads extends Command
{
    protected $signature = 'leads:release-closed {--dry-run : Only list what would change}';

    protected $description = 'Unassign every Closed / Not Interested / Wrong Number lead, so it leaves the counselor lists (website and NC app)';

    public function handle(): int
    {
        $leads = Lead::with('assignedTo:id,name')
            ->whereIn('status', LeadGuard::CLOSING_STATUSES)
            ->whereNotNull('assigned_to')
            ->orderBy('id')
            ->get();

        if ($leads->isEmpty()) {
            $this->info('No closed lead is assigned to a counselor.');

            return self::SUCCESS;
        }

        $this->table(['Lead', 'Name', 'Status', 'Counselor'], $leads->map(fn (Lead $l) => [
            '#'.$l->id, $l->name, Lead::statusLabel($l->status), $l->assignedTo?->name ?? '#'.$l->assigned_to,
        ])->all());

        if ($this->option('dry-run')) {
            $this->info($leads->count().' closed lead(s) would be unassigned. Run again without --dry-run to do it.');

            return self::SUCCESS;
        }

        foreach ($leads as $lead) {
            // The updated hook writes "Counselor changed from X to nobody".
            $lead->update(['assigned_to' => null]);
        }
        $this->info($leads->count().' closed lead(s) unassigned.');

        return self::SUCCESS;
    }
}
