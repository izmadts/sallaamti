<?php

namespace App\Console\Commands;

use App\Support\LeadSearch;
use Illuminate\Console\Command;

// NC smart search (29 Dec 2026): fills leads.phone_key (last 10 digits of
// the phone). The migration already runs it once; run it again with
// --dry-run first if leads were ever written around the Lead model.
class FillLeadPhoneKeys extends Command
{
    protected $signature = 'leads:phone-keys {--dry-run : Only count what would change}';

    protected $description = 'Fill the searchable phone key (last 10 digits) on leads';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $n = LeadSearch::fillPhoneKeys($dry);
        $this->info(($dry ? 'Would update ' : 'Updated ') . $n . ' lead(s).');

        return self::SUCCESS;
    }
}
