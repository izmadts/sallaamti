<?php

namespace App\Console\Commands;

use App\Models\NikahProfile;
use App\Support\NikahOptions;
use App\Support\NikahRequirements;
use Illuminate\Console\Command;

/**
 * Owner, 1 Jan 2027: the "minimum education" check only understands the
 * dropdown values. This lists profiles whose education / pref_education is
 * old free text, and how the matcher reads it ("Fsc" = Intermediate, "koi
 * bhi" = Any; anything it can't read rules nobody out).
 *
 * --fix rewrites a value that only differs in case or spacing to the
 * dropdown spelling; everything else is left for the office to correct.
 */
class NikahEducationCheck extends Command
{
    protected $signature = 'nikah:education-check {--fix : Rewrite values that only differ in case / spacing} {--dry-run : Only report (default)}';

    protected $description = 'Report Nikah profiles whose education or minimum education is outside the dropdown list';

    /** How the matcher reads a free-text value (1 Jan 2027). */
    private static function reading(int|string|null $level): string
    {
        return match (true) {
            $level === 'any' => 'Any (nobody ruled out)',
            $level === null => 'not understood (nobody ruled out)',
            $level === 0 => 'below Matric',
            default => array_search($level, NikahRequirements::EDUCATION_RANK, true) ?: (string) $level,
        };
    }

    public function handle(): int
    {
        $fix = (bool) $this->option('fix') && ! $this->option('dry-run');
        $rows = [];
        $fixed = 0;

        NikahProfile::query()->select(['id', 'education', 'pref_education'])->chunkById(500, function ($profiles) use (&$rows, &$fixed, $fix) {
            foreach ($profiles as $p) {
                $changes = [];
                foreach (['education', 'pref_education'] as $field) {
                    $value = trim((string) $p->{$field});
                    if ($value === '' || ($field === 'pref_education' && strcasecmp($value, NikahOptions::ANY) === 0)) {
                        continue;
                    }
                    $option = NikahRequirements::educationOption($value);
                    if ($option === $value) {
                        continue;
                    }
                    if ($option !== null) {
                        $changes[$field] = $option;
                        $rows[] = [$p->id, $field, $value, '→ '.$option];
                    } else {
                        $rows[] = [$p->id, $field, $value, 'understood as: '.self::reading(NikahRequirements::educationLevelFromText($value, $field === 'education'))];
                    }
                }
                if ($fix && $changes) {
                    NikahProfile::whereKey($p->id)->update($changes);
                    $fixed++;
                }
            }
        });

        if (! $rows) {
            $this->info('All education values are from the dropdown list.');

            return self::SUCCESS;
        }

        $this->table(['Profile', 'Field', 'Value', 'Result'], $rows);
        $this->line(count($rows).' value(s) outside the list.');
        $this->line($fix ? "Fixed spelling on {$fixed} profile(s)." : 'Dry run: nothing changed. Add --fix to correct the spelling-only ones.');

        return self::SUCCESS;
    }
}
