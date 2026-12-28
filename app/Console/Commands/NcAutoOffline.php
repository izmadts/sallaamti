<?php

namespace App\Console\Commands;

use App\Support\NcPresence;
use Illuminate\Console\Command;

// Every 5 minutes: an Online counselor with nothing happening gets a push,
// and goes Offline (auto_offline) if still nothing after the grace minutes.
class NcAutoOffline extends Command
{
    protected $signature = 'nc:auto-offline';

    protected $description = 'Remind, then switch Offline, Nikah Counselors who are Online but inactive';

    public function handle(): int
    {
        $r = NcPresence::sweep();
        $this->info("{$r['reminded']} reminded, {$r['offline']} switched Offline.");

        return self::SUCCESS;
    }
}
