<?php

namespace App\Console\Commands;

use App\Models\Lead;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// Owner, 2 Jan 2027 ("cities accurate names ke sath merge ho jana chahye"):
// the Admin > Leads city filter listed "Dear Ghazi Khan", "Dera Ghazi Khan"
// and "Dgkhan" separately. New leads are cleaned on save (Lead::normalizeCity);
// this cleans the ones already there. Run with --dry-run first.
class NormalizeLeadCities extends Command
{
    protected $signature = 'leads:normalize-cities {--dry-run : Only list what would change}';

    protected $description = 'Merge misspelled / short lead city names into one correct name';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $rows = [];
        $leads = 0;

        $cities = Lead::query()->whereNotNull('city')->where('city', '!=', '')
            ->selectRaw('city, COUNT(*) as n')->groupBy('city')->orderBy('city')->get();

        foreach ($cities as $row) {
            [$clean, $area] = Lead::cityAndArea($row->city);
            if ($clean === $row->city) {
                continue;
            }
            $rows[] = [$row->city, $clean ?? '(empty)', $area ?? '', $row->n];
            $leads += (int) $row->n;
            if (! $dry) {
                // No model events: only the name changes (and the area goes
                // to the notes), nothing else should react.
                foreach (DB::table('leads')->where('city', $row->city)->get(['id', 'notes']) as $lead) {
                    DB::table('leads')->where('id', $lead->id)->update([
                        'city' => $clean,
                        'notes' => Lead::notesWithArea($lead->notes, $area),
                    ]);
                }
            }
        }

        if ($rows) {
            $this->table(['Written as', 'City', 'Area (to notes)', 'Leads'], $rows);
        }
        $this->info(($dry ? 'Would change ' : 'Changed ') . count($rows) . " spelling(s) on {$leads} lead(s).");
        if (! $dry) {
            Cache::forget('admin.leads.city-counts');
        }

        return self::SUCCESS;
    }
}
