<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\NikahProfile;
use Illuminate\Console\Command;

// Owner, 25 Dec 2026 ("Duplicate lead na bane"): joins each existing Nikah
// profile to the office lead with its member's phone, the way new profiles
// are joined (Lead::linkProfile). Run with --dry-run first.
class LinkLeadsToProfiles extends Command
{
    protected $signature = 'leads:link-profiles {--dry-run : Only list what would be joined}';

    protected $description = 'Join existing Nikah profiles to the office lead with the same phone number';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $linked = 0;

        NikahProfile::with('user')->chunkById(200, function ($profiles) use ($dry, &$linked) {
            foreach ($profiles as $profile) {
                if (Lead::where('nikah_profile_id', $profile->id)->exists()) {
                    continue;
                }
                $key = Lead::phoneKey($profile->user?->phone);
                if (! $key) {
                    continue;
                }
                $candidate = Lead::whereNull('nikah_profile_id')->where('interest', 'nikah')
                    ->where('phone', 'like', '%' . $key)
                    ->whereNotIn('status', \App\Support\LeadGuard::CLOSING_STATUSES)
                    ->orderByRaw('assigned_to IS NULL')->orderBy('id')->first();
                if (! $candidate) {
                    continue;
                }

                $linked++;
                $this->line("Lead #{$candidate->id} ({$candidate->name}) -> profile #{$profile->id} (" . ($profile->user?->name ?? '?') . ')');
                if (! $dry) {
                    Lead::linkProfile($profile);
                }
            }
        });

        $this->info(($dry ? 'Would join ' : 'Joined ') . $linked . ' lead(s).');

        return self::SUCCESS;
    }
}
