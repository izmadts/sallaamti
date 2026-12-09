<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\MemberJourney;
use Illuminate\Console\Command;

// Fills users.journey_level, the level shown on every member's picture
// (owner, 9 Dec 2026). Run once after deploying it; after that the level is
// raised whenever a member's journey is worked out (opening the app, the
// journey page). Safe to re-run: a level never goes down. Posts no level
// milestones on the Wall, so a deploy does not flood it.
class SyncJourneyLevels extends Command
{
    protected $signature = 'journey:sync-levels';

    protected $description = 'Save each active member\'s current level for their picture';

    public function handle(): int
    {
        $raised = 0;
        $byLevel = [];
        MemberJourney::$quiet = true;

        try {
            User::query()->where('is_active', true)->whereNull('deactivated_at')
                ->chunkById(200, function ($users) use (&$raised, &$byLevel) {
                    foreach ($users as $user) {
                        $before = (int) $user->journey_level;
                        try {
                            MemberJourney::for($user);
                        } catch (\Throwable $e) {
                            report($e);

                            continue;
                        }
                        $level = MemberJourney::shownLevel($user);
                        $byLevel[$level] = ($byLevel[$level] ?? 0) + 1;
                        if ($level > $before) {
                            $raised++;
                        }
                    }
                });
        } finally {
            MemberJourney::$quiet = false;
        }

        ksort($byLevel);
        $this->table(['Level', 'Members'], collect($byLevel)->map(fn ($n, $l) => [$l, $n])->values()->all());
        $this->info("Levels saved. Raised: {$raised}");

        return self::SUCCESS;
    }
}
