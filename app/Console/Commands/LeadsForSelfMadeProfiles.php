<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\NikahProfile;
use Illuminate\Console\Command;

// Owner, 29 Dec 2026: members who made their own Nikah profile before
// Lead::createForSelfMadeProfile() existed have no lead, so the office could
// not find them in Admin > Leads or give them a counselor. Safe to re-run.
class LeadsForSelfMadeProfiles extends Command
{
    protected $signature = 'leads:self-made-profiles {--dry-run : List what would be made without writing anything}';

    protected $description = 'Give every member-made Nikah profile without a lead an unassigned lead (or join it to their existing lead)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $linked = Lead::whereNotNull('nikah_profile_id')->pluck('nikah_profile_id')->map(fn ($id) => (int) $id)->flip();
        $count = 0;

        NikahProfile::with('user')->whereNull('created_by')->where(fn ($q) => $q->where('is_demo', false)->orWhereNull('is_demo'))->orderBy('id')
            ->chunkById(200, function ($profiles) use ($linked, $dryRun, &$count) {
                foreach ($profiles as $profile) {
                    if ($linked->has($profile->id)) {
                        continue;
                    }
                    $lead = $dryRun
                        ? Lead::createForSelfMadeProfile($profile, true)
                        : (Lead::linkProfile($profile) ?? Lead::createForSelfMadeProfile($profile));
                    if ($lead) {
                        $count++;
                        $this->line("Profile #{$profile->id} ({$profile->user?->name})" . ($lead->exists ? " → lead #{$lead->id}" : ' → new lead'));
                        if (! $dryRun && $lead->exists) {
                            $lead->applyAutoStatus(Lead::statusFromProfile($profile, true));
                        }
                    }
                }
            });

        $this->info(($dryRun ? 'Would give ' : 'Gave ') . "{$count} profile(s) a lead.");

        return self::SUCCESS;
    }
}
