<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\LeadStatusChange;
use App\Models\NikahProfile;
use App\Support\NcWork;
use Carbon\Carbon;
use Illuminate\Console\Command;

// Owner, 2 Jan 2027 ("today verified correct show nai ho rhy, double check
// karo"): the counselors' Verified count (NC app My work, Admin > Nikah
// Counselors) reads the lead status history. This lists every profile
// verified on the given days and shows whether its lead's "Verified" row is
// there and which counselor it counts for. --fix adds the missing rows for
// the counselor who holds the lead now.
class NcVerifiedCheck extends Command
{
    protected $signature = 'nc:verified-check
        {--from= : First day, Y-m-d (Pakistan time). Default today}
        {--to= : Last day, Y-m-d. Default the same as --from}
        {--fix : Add the missing Verified rows for the counselor holding the lead now}';

    protected $description = 'Check that every profile verified on these days counts for its counselor';

    public function handle(): int
    {
        $fromDay = $this->option('from') ?: NcWork::today();
        $toDay = $this->option('to') ?: $fromDay;
        $tz = config('app.timezone');
        $from = Carbon::parse($fromDay, NcWork::TZ)->startOfDay()->setTimezone($tz);
        $to = Carbon::parse($toDay, NcWork::TZ)->endOfDay()->setTimezone($tz);
        $fix = (bool) $this->option('fix');

        // Every way a profile gets verified sets matchmaking_opt_in_at = now().
        $profiles = NikahProfile::with('user:id,name,phone')
            ->where('verification_status', 'verified')
            ->whereBetween('matchmaking_opt_in_at', [$from, $to])
            ->orderBy('matchmaking_opt_in_at')
            ->get();

        $rows = [];
        $problems = 0;
        $fixed = 0;

        foreach ($profiles as $profile) {
            $verifiedAt = $profile->matchmaking_opt_in_at;
            $leads = Lead::forProfile($profile)->load('assignedTo:id,name');
            $name = ($profile->user?->name ?? '?') . ' #' . $profile->id;
            $when = $verifiedAt->copy()->setTimezone(NcWork::TZ)->format('d M H:i');

            if ($leads->isEmpty()) {
                $problems++;
                $rows[] = [$name, $when, '-', '-', '-', '-', 'NO LEAD: no lead with this profile or phone'];
                continue;
            }

            foreach ($leads as $lead) {
                $row = LeadStatusChange::where('lead_id', $lead->id)->where('to_status', 'verified')
                    ->whereBetween('changed_at', [$verifiedAt->copy()->subDay(), $to->copy()->addDay()])
                    ->latest('changed_at')->first();
                $holder = $lead->assignedTo?->name ?? '(no counselor)';
                $countsFor = $row ? ($row->assigned_to ? (\App\Models\User::whereKey($row->assigned_to)->value('name') ?? '#' . $row->assigned_to) : '(nobody)') : '-';

                $note = 'OK';
                if ($lead->status !== 'verified') {
                    $note = 'Lead status is ' . Lead::statusLabel($lead->status) . ', not Verified';
                } elseif (! $row) {
                    $note = 'MISSING: no Verified row in the history';
                } elseif (! $row->assigned_to) {
                    $note = 'Lead had no counselor when verified';
                } elseif ($lead->assigned_to && $row->assigned_to !== $lead->assigned_to) {
                    $note = 'Counted for an earlier counselor';
                }

                if ($note !== 'OK') {
                    $problems++;
                }

                if ($fix && ! $row && $lead->assigned_to) {
                    LeadStatusChange::create([
                        'lead_id' => $lead->id,
                        'from_status' => $lead->status === 'verified' ? 'pending_payment' : $lead->status,
                        'to_status' => 'verified',
                        'assigned_to' => $lead->assigned_to,
                        'changed_by' => null,
                        'changed_at' => $verifiedAt,
                        'backfilled' => true,
                    ]);
                    $fixed++;
                    $note .= ' -> FIXED';
                }

                $rows[] = [$name, $when, '#' . $lead->id, Lead::statusLabel($lead->status), $holder, $countsFor, $note];
            }
        }

        $this->info("Profiles verified {$fromDay}" . ($toDay !== $fromDay ? " to {$toDay}" : '') . ' (Pakistan time): ' . $profiles->count());
        if ($rows) {
            $this->table(['Profile', 'Verified at', 'Lead', 'Lead status', 'Counselor now', 'Counts for', 'Check'], $rows);
        }
        $this->line($problems ? "{$problems} row(s) need a look." : 'Everything counts correctly.');
        if ($fixed) {
            $this->info("Added {$fixed} missing Verified row(s).");
        } elseif ($problems && ! $fix) {
            $this->line('Run again with --fix to add the missing Verified rows for the counselor holding each lead.');
        }

        return self::SUCCESS;
    }
}
