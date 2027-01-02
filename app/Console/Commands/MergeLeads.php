<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\User;
use App\Support\LeadDuplicates;
use Illuminate\Console\Command;

// Owner, 2 Jan 2027 (lead #2875 of Gull Sameen and own-profile lead #2884 are
// one client, Usman Safdar, with different numbers): Admin > Leads >
// Duplicates only groups leads that share a number or email, so this merges
// two leads by id, the same way (LeadDuplicates::merge). The kept lead then
// takes its status from the Nikah profile, so a verified profile counts as
// Verified for the counselor holding the kept lead.
class MergeLeads extends Command
{
    protected $signature = 'leads:merge
        {keep : Id of the lead to keep (the counselor\'s lead)}
        {other : Id of the duplicate lead to merge into it}
        {--dry-run : Only show what would happen}';

    protected $description = 'Merge one lead into another by id (for duplicates with different numbers)';

    public function handle(): int
    {
        $keep = Lead::with('assignedTo:id,name')->find($this->argument('keep'));
        $other = Lead::with('assignedTo:id,name')->find($this->argument('other'));
        if (! $keep || ! $other) {
            $this->error('Lead not found.');

            return self::FAILURE;
        }

        $show = fn (Lead $l) => "#{$l->id} {$l->name} · " . ($l->phone ?: $l->email ?: 'no phone') . ' · ' . Lead::statusLabel($l->status)
            . ' · ' . ($l->assignedTo?->name ?? 'no counselor') . ' · profile ' . ($l->nikah_profile_id ? '#' . $l->nikah_profile_id : '-');
        $this->line('Keep:  ' . $show($keep));
        $this->line('Merge: ' . $show($other));

        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing changed.');

            return self::SUCCESS;
        }

        $by = User::role('admin')->orderBy('id')->first();
        if (! $by) {
            $this->error('No admin user found.');

            return self::FAILURE;
        }
        if ($refusal = LeadDuplicates::merge($keep, $other, $by)) {
            $this->error($refusal);

            return self::FAILURE;
        }

        $keep = $keep->fresh();
        if ($keep->nikah_profile_id) {
            $keep->applyAutoStatus(Lead::statusForLinkedProfile((int) $keep->nikah_profile_id));
        }
        if (LeadDuplicates::$lastNote) {
            $this->warn(LeadDuplicates::$lastNote);
        }
        $this->info("Merged #{$other->id} into #{$keep->id}. Now: " . $show($keep->fresh()->load('assignedTo:id,name')));

        return self::SUCCESS;
    }
}
