<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\MatchmakingTimelineEvent;
use App\Models\NikahProfile;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Owner's data check (21 Nov 2026). Read-only unless --fix:
//  1. Verified profiles with no lead linked — count, and where they came from
//     (app / website / Nikah Counselor / admin).
//  2. Leads marked Verified (or the old Paid) whose profile is not verified —
//     should be 0.
//  3. Leads whose phone matches an account/profile but are not linked
//     (+92 / 0 / spaces ignored). --fix links them and sets the status from
//     the profile (statusFromProfile()).
class LeadsDataCheck extends Command
{
    protected $signature = 'leads:data-check {--fix : Link the phone-matched leads (check 3) and set their status from the profile}';

    protected $description = "Owner's leads data check: unlinked verified profiles, wrong Verified leads, phone matches to link.";

    public function handle(): int
    {
        $fix = (bool) $this->option('fix');

        // ---- 1 ----
        $linkedProfileIds = Lead::whereNotNull('nikah_profile_id')->pluck('nikah_profile_id')->flip();
        $leadPhoneKeys = Lead::where('interest', 'nikah')->whereNotNull('phone')->pluck('phone')->map(fn ($p) => Lead::phoneKey($p))->filter()->flip();
        $appUserIds = $this->appUserIds();

        $sources = ['app' => 0, 'website' => 0, 'nikah_counselor' => 0, 'admin' => 0];
        $unlinked = [];
        NikahProfile::with('user:id,phone')->where('verification_status', 'verified')->orderBy('id')
            ->chunk(500, function ($profiles) use ($linkedProfileIds, $leadPhoneKeys, $appUserIds, &$sources, &$unlinked) {
                foreach ($profiles as $p) {
                    if (isset($linkedProfileIds[$p->id])) {
                        continue;
                    }
                    $source = $this->sourceOf($p, $appUserIds);
                    $sources[$source]++;
                    $key = Lead::phoneKey($p->user?->phone);
                    $unlinked[] = [$p->id, $source, $key && isset($leadPhoneKeys[$key]) ? 'yes' : 'no'];
                }
            });

        $this->info('1. Verified profiles with no linked lead: ' . count($unlinked));
        foreach ($sources as $s => $n) {
            $this->line('   ' . str_pad($s, 18) . $n);
        }
        if ($unlinked) {
            $this->table(['Profile #', 'Came from', 'A lead has the same phone'], array_slice($unlinked, 0, 50));
            if (count($unlinked) > 50) {
                $this->line('   (first 50 shown)');
            }
        }
        $this->newLine();

        // ---- 2 ----
        $wrong = Lead::with('nikahProfile:id,verification_status')
            ->whereIn('status', ['verified', 'paid'])
            ->get()
            ->filter(fn (Lead $l) => $l->nikahProfile?->verification_status !== 'verified');
        $this->info('2. Leads marked Verified/Paid whose profile is not verified (should be 0): ' . $wrong->count());
        if ($wrong->isNotEmpty()) {
            $this->table(['Lead #', 'Status', 'Profile #', 'Profile verification'], $wrong->take(50)->map(fn (Lead $l) => [
                $l->id, $l->status, $l->nikah_profile_id ?? '-', $l->nikahProfile?->verification_status ?? 'no profile',
            ])->all());
        }
        $this->newLine();

        // ---- 3 ----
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

        $matches = [];
        Lead::whereNull('nikah_profile_id')->where('interest', 'nikah')->whereNotNull('phone')->orderBy('id')->chunk(500, function ($leads) use ($byKey, &$matches) {
            foreach ($leads as $lead) {
                $uid = $byKey[Lead::phoneKey($lead->phone)] ?? null;
                if ($uid) {
                    $matches[] = [$lead, User::with('nikahProfile')->find($uid)];
                }
            }
        });

        $withProfile = array_filter($matches, fn ($m) => $m[1]?->nikahProfile);
        $this->info('3. Unlinked leads whose phone matches an account: ' . count($matches) . ' (' . count($withProfile) . ' with a Nikah profile)');
        $rows = [];
        foreach ($matches as [$lead, $user]) {
            $profile = $user?->nikahProfile;
            $new = Lead::statusFromProfile($profile, true);
            $rows[] = [$lead->id, $lead->status, $user?->id, $profile?->id ?? '-', $lead->status === 'closed' ? 'closed (kept)' : $new];
            if ($fix) {
                $changes = $profile ? ['nikah_profile_id' => $profile->id] : [];
                if ($lead->status !== 'closed' && $new && $new !== $lead->status) {
                    $changes['status'] = $new;
                }
                if ($changes) {
                    $lead->forceFill($changes)->saveQuietly();
                    MatchmakingTimelineEvent::log($lead, $profile, $profile ? 'profile_linked' : 'status_changed',
                        ($profile ? "Linked to Nikah profile #{$profile->id} by phone number" : 'Account found by phone number')
                        . ' (data check); status ' . Lead::statusLabel($lead->status) . '.');
                }
            }
        }
        if ($rows) {
            $this->table(['Lead #', 'Status now', 'User #', 'Profile #', 'New status'], array_slice($rows, 0, 50));
        }
        $this->info($fix ? 'Linked/updated ' . count($rows) . ' lead(s).' : 'Nothing changed. Run with --fix to link them.');

        // ---- 2 (fix) ----
        // After linking, any lead still marked Verified without a verified
        // profile gets the status its account/profile really gives it. A
        // link to a profile that no longer exists (deleted) is cleared.
        if ($fix) {
            $this->newLine();
            $corrected = 0;
            $still = Lead::with('nikahProfile')->where('status', 'verified')->get()
                ->filter(fn (Lead $l) => $l->nikahProfile?->verification_status !== 'verified');
            foreach ($still as $lead) {
                $changes = [];
                $profile = $lead->nikahProfile;
                if ($lead->nikah_profile_id && !$profile) {
                    $changes['nikah_profile_id'] = null;
                }
                $hasAccount = (bool) $profile;
                if (!$profile && $lead->phone) {
                    $uid = $byKey[Lead::phoneKey($lead->phone)] ?? null;
                    if ($uid) {
                        $hasAccount = true;
                        $profile = User::find($uid)?->nikahProfile;
                        if ($profile) {
                            $changes['nikah_profile_id'] = $profile->id;
                        }
                    }
                }
                $changes['status'] = Lead::statusFromProfile($profile, $hasAccount) ?? 'contacted';
                $lead->forceFill($changes)->saveQuietly();
                MatchmakingTimelineEvent::log($lead, $profile, 'status_changed',
                    'Status corrected to ' . Lead::statusLabel($changes['status']) . ' (data check: was Verified without a verified profile'
                    . (array_key_exists('nikah_profile_id', $changes) && $changes['nikah_profile_id'] === null ? '; linked profile no longer exists' : '') . ').');
                $corrected++;
            }
            $this->info("2 (fix). Verified leads without a verified profile corrected: {$corrected}");
        }

        return self::SUCCESS;
    }

    // Users who have used the mobile app (an app device token or an API token).
    private function appUserIds(): array
    {
        $ids = [];
        foreach (['device_tokens' => 'user_id', 'personal_access_tokens' => 'tokenable_id'] as $table => $col) {
            if (DB::getSchemaBuilder()->hasTable($table)) {
                $q = DB::table($table)->distinct();
                if ($table === 'personal_access_tokens') {
                    $q->where('tokenable_type', User::class);
                }
                foreach ($q->pluck($col) as $id) {
                    $ids[$id] = true;
                }
            }
        }

        return $ids;
    }

    private function sourceOf(NikahProfile $p, array $appUserIds): string
    {
        if ($p->created_by && $p->created_by !== $p->user_id) {
            $creator = User::find($p->created_by);

            return $creator && $creator->hasRole('matchmaker') ? 'nikah_counselor' : 'admin';
        }

        return isset($appUserIds[$p->user_id]) ? 'app' : 'website';
    }
}
