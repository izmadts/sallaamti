<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Console\Command;

// One-off (and safe to re-run) status refresh for existing leads (owner,
// 12 Nov 2026): verified profile -> Verified, profile made but fee unpaid ->
// Pending Payment, profile under review -> Profile Pending, account but no
// profile -> Account Registered. (Matched is staff-only since 13 Nov 2026: an
// accepted interest only shares contact details, it is not a rishta.) A lead is
// matched to its account by the linked profile, else by phone (last 10
// digits, only when exactly one account has that number). Leads marked Not
// Interested / Number Not Valid / Closed are never touched.
class SyncLeadStatuses extends Command
{
    protected $signature = 'leads:sync-statuses {--dry-run : Only show what would change} {--fix-matched : Undo the automatic Matched status set from accepted interests (13 Nov 2026)}';

    protected $description = 'Set lead statuses from the linked account/Nikah profile (Verified, Pending Payment, Profile Pending, Account Registered). Matched is set by staff only.';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        // Owner (30 Nov 2026): Not Interested and Wrong Number are statuses
        // again. Leads the 29 Nov run folded from them into Closed go back,
        // if nobody has changed them since.
        $restored = [];
        $back = ['Not interested' => 'not_interested', 'Number not valid' => 'number_not_valid'];
        foreach ($back as $oldLabel => $key) {
            $ids = \App\Models\MatchmakingTimelineEvent::where('event_type', 'status_changed')
                ->where('description', 'like', 'Status changed from "' . $oldLabel . '" to Closed (lead statuses reduced to six).')
                ->pluck('lead_id')->unique();
            foreach (Lead::whereIn('id', $ids)->where('status', 'closed')->get() as $lead) {
                $restored[$key] = ($restored[$key] ?? 0) + 1;
                if (!$dry) {
                    $lead->forceFill(['status' => $key])->saveQuietly();
                    \App\Models\MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'status_changed', 'Status set back to ' . Lead::statusLabel($key) . ' (status available again).');
                }
            }
        }
        if ($restored) {
            $this->info('Back from Closed to their own status:');
            foreach ($restored as $k => $n) {
                $this->line('  closed -> ' . str_pad($k, 28) . $n);
            }
            $this->newLine();
        }

        // Step 1 (owner, 21 Nov 2026): fold the old status keys into the
        // final six — Hot/Interested -> Follow-up, Registered -> Profile ·
        // Payment Pending, Paid/Matched -> Verified, Not Interested/Number
        // Not Valid -> Closed. Timeline note on every lead moved.
        $legacy = [];
        foreach (Lead::LEGACY_STATUS_MAP as $old => $new) {
            Lead::where('status', $old)->orderBy('id')->chunk(500, function ($leads) use ($old, $new, $dry, &$legacy) {
                foreach ($leads as $lead) {
                    $legacy["{$old} -> {$new}"] = ($legacy["{$old} -> {$new}"] ?? 0) + 1;
                    if (!$dry) {
                        $lead->forceFill(['status' => $new])->saveQuietly();
                        \App\Models\MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'status_changed', "Status changed from \"" . ucfirst(str_replace('_', ' ', $old)) . "\" to " . Lead::statusLabel($new) . ' (lead statuses reduced to six).');
                    }
                }
            });
        }
        if ($legacy) {
            $this->info('Old statuses folded into the six:');
            ksort($legacy);
            foreach ($legacy as $k => $n) {
                $this->line('  ' . str_pad($k, 38) . $n);
            }
            $this->info(($dry ? 'Would move ' : 'Moved ') . array_sum($legacy) . ' lead(s).');
            $this->newLine();
        }
        if ($dry && $legacy) {
            $this->comment('Step 2 below is computed on the current (old) statuses; re-run --dry-run after the real run for the exact figures.');
        }

        // phone key -> user id, only for numbers that belong to one account.
        $byKey = [];
        User::whereNotNull('phone')->select('id', 'phone')->orderBy('id')->chunk(1000, function ($users) use (&$byKey) {
            foreach ($users as $u) {
                $k = Lead::phoneKey($u->phone);
                if ($k) {
                    $byKey[$k] = array_key_exists($k, $byKey) ? false : $u->id;
                }
            }
        });

        // --fix-matched: leads the first refresh moved to Matched automatically
        // (and nobody changed by hand since) go back into the normal refresh.
        $statuses = $dry ? array_merge(Lead::AUTO_FROM_STATUSES, ['hot', 'interested', 'registered', 'paid']) : Lead::AUTO_FROM_STATUSES;
        $autoMatchedIds = [];
        if ($this->option('fix-matched')) {
            foreach (Lead::where('status', 'matched')->get(['id']) as $l) {
                $last = \App\Models\MatchmakingTimelineEvent::where('lead_id', $l->id)->where('event_type', 'status_changed')->latest('id')->first();
                if ($last && str_starts_with($last->description, 'Status changed automatically to Matched')) {
                    $autoMatchedIds[] = $l->id;
                }
            }
            $statuses[] = 'matched';
        }

        $changes = [];
        Lead::with('nikahProfile')
            // Nikah leads only; the column does not exist yet when the older
            // migrations run this command on a fresh database.
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('leads', 'interest'), fn ($q) => $q->where('interest', 'nikah'))
            ->whereIn('status', $statuses)->orderBy('id')->chunk(500, function ($leads) use ($byKey, $autoMatchedIds, $dry, &$changes) {
            foreach ($leads as $lead) {
                if ($lead->status === 'matched' && !in_array($lead->id, $autoMatchedIds, true)) {
                    continue; // set by staff: keep
                }
                $profile = $lead->nikahProfile;
                $hasAccount = (bool) $profile;
                if (!$profile) {
                    $uid = $byKey[Lead::phoneKey($lead->phone)] ?? null;
                    if ($uid) {
                        $hasAccount = true;
                        $profile = User::find($uid)?->nikahProfile;
                    }
                }
                $status = Lead::statusFromProfile($profile, $hasAccount) ?? ($lead->status === 'matched' ? 'new' : null);
                // In a dry run old keys are still in place: judge them as the
                // status step 1 would give them.
                $from = Lead::LEGACY_STATUS_MAP[$lead->status] ?? $lead->status;
                if ($lead->status === 'matched' ? (!$status || $status === $lead->status) : !Lead::canAutoMove($from, $status)) {
                    continue;
                }
                $changes[$lead->status . ' -> ' . $status] = ($changes[$lead->status . ' -> ' . $status] ?? 0) + 1;
                if (!$dry) {
                    $lead->forceFill(['status' => $status])->saveQuietly();
                    \App\Models\MatchmakingTimelineEvent::log($lead, $profile, 'status_changed', 'Status changed automatically to ' . Lead::statusLabel($status) . ' (status refresh).');
                }
            }
        });

        $this->info('Statuses refreshed from the linked account/profile:');
        ksort($changes);
        foreach ($changes as $k => $n) {
            $this->line(str_pad($k, 40) . $n);
        }
        $this->info(($dry ? 'Would change ' : 'Changed ') . array_sum($changes) . ' lead(s).');

        return self::SUCCESS;
    }
}
