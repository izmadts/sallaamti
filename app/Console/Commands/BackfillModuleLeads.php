<?php

namespace App\Console\Commands;

use App\Models\ChallengeParticipant;
use App\Models\CounselingBooking;
use App\Models\Lead;
use App\Models\QuranAdmission;
use App\Support\ModuleLeads;
use Illuminate\Console\Command;

// Owner (5 Dec 2026): leads for Quran admissions, counseling bookings and
// challenge joins that happened before leads were made automatically.
// Safe to re-run: one lead per person per purpose, no repeated notes.
class BackfillModuleLeads extends Command
{
    protected $signature = 'leads:backfill-modules {--dry-run : Only count what would be done}';

    protected $description = 'Create leads for existing Quran admissions, counseling bookings and challenge joins.';

    public function handle(): int
    {
        $sets = [
            'Quran admissions' => [QuranAdmission::with('user', 'course'), fn ($r) => ModuleLeads::fromQuranAdmission($r)],
            'Counseling bookings' => [CounselingBooking::with('member'), fn ($r) => ModuleLeads::fromCounselingBooking($r)],
            'Challenge joins' => [ChallengeParticipant::with('user', 'challenge'), fn ($r) => ModuleLeads::fromChallengeJoin($r)],
        ];
        $before = Lead::count();

        foreach ($sets as $label => [$query, $fn]) {
            $total = (clone $query)->count();
            $this->line("{$label}: {$total}");
            if ($this->option('dry-run')) {
                continue;
            }
            $query->orderBy('id')->chunk(200, function ($rows) use ($fn) {
                foreach ($rows as $row) {
                    $fn($row);
                }
            });
        }

        if ($this->option('dry-run')) {
            $this->comment('Dry run: nothing was created.');
        } else {
            $this->info('New leads created: ' . (Lead::count() - $before));
        }

        return self::SUCCESS;
    }
}
