<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\MatchmakingTimelineEvent;
use App\Models\NikahProfile;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Owner, 29 Dec 2026: one lead per person. A lead's phone number (the last 10
// digits, however it is typed) and its email are unique across ALL leads,
// whatever the "Lead for". Adding the same number / email again is refused
// with a link to the lead that has it, so the CR / NC opens that one and sees
// its record and status instead of making a second one. Duplicates from
// before this are listed in Admin > Leads > Duplicates and merged there.
class LeadDuplicates
{
    // A note for the admin from the last merge (e.g. a payment on the joined profile to check).
    public static ?string $lastNote = null;

    // Tables whose lead_id simply moves to the kept lead on a merge.
    // lead_shortlist_items and matchmaking_requirements have their own rules.
    private const MOVE_TABLES = [
        'matchmaking_timeline_events', 'proposal_batches', 'matchmaking_consents',
        'matchmaking_consent_requests', 'lead_client_messages', 'lead_message_reports',
        'lead_close_requests', 'lead_reopen_requests', 'counselor_change_requests',
        'lead_status_changes', 'nc_activity_events', 'nikah_contact_requests',
    ];

    public static function emailKey(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email !== '' ? $email : null;
    }

    /** The other lead that already has this phone or email, else null. */
    public static function find(?string $phone, ?string $email, ?int $exceptId = null): ?Lead
    {
        $key = Lead::phoneKey($phone);
        $mail = self::emailKey($email);
        if (! $key && ! $mail) {
            return null;
        }

        if ($key) {
            $byPhone = Lead::where('phone', 'like', '%' . substr($key, -4) . '%')
                ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
                ->orderBy('id')
                ->get(['id', 'phone'])
                ->first(fn (Lead $l) => Lead::phoneKey($l->phone) === $key);
            if ($byPhone) {
                return Lead::find($byPhone->id);
            }
        }
        if ($mail) {
            return Lead::whereRaw('LOWER(TRIM(email)) = ?', [$mail])
                ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
                ->orderBy('id')->first();
        }

        return null;
    }

    // Which field matched, for the form error.
    public static function field(Lead $existing, ?string $phone): string
    {
        $key = Lead::phoneKey($phone);

        return $key && Lead::phoneKey($existing->phone) === $key ? 'phone' : 'email';
    }

    /** What the person adding the lead may see of the existing one, with a link they can open. */
    public static function reference(Lead $lead, ?User $viewer = null): array
    {
        $viewer ??= auth()->user();
        $lead->loadMissing('assignedTo:id,name');
        $url = null;
        if ($viewer) {
            if ($viewer->hasRole('admin') || $viewer->can('leads.manage')) {
                $url = route('admin.leads.show', $lead);
            } elseif ((int) $lead->assigned_to === (int) $viewer->id
                || ($viewer->hasAnyRole(['matchmaker', 'matchmaker_trainee']) && $viewer->can('leads.view'))) {
                $url = route('matchmaker.clients.show', $lead);
            }
        }

        return [
            'id' => $lead->id,
            'name' => $lead->name,
            'phone' => $viewer ? LeadGuard::phoneForViewer($lead) : null,
            'email' => $lead->email,
            'status' => $lead->status,
            'status_label' => Lead::statusLabel($lead->status, true),
            'status_style' => Lead::statusStyle($lead->status),
            'interest_label' => Lead::interestLabel($lead->interest),
            'counselor' => $lead->assignedTo?->name,
            'created_at' => $lead->created_at?->format('d M Y'),
            'url' => $url,
        ];
    }

    public static function message(Lead $lead): string
    {
        return __('db.This number or email is already on lead #:id (:name, :status, counselor: :counselor). Open that lead instead of adding it again.', [
            'id' => $lead->id,
            'name' => $lead->name,
            'status' => Lead::statusLabel($lead->status, true),
            'counselor' => $lead->assignedTo?->name ?? __('db.Unassigned'),
        ]);
    }

    /** Refuses the save: the error under the field, the existing lead flashed for the reference box. */
    public static function refuse(Lead $existing, ?string $phone): never
    {
        if (! request()->expectsJson()) {
            session()->flash('duplicate_lead', self::reference($existing));
        }

        throw ValidationException::withMessages([self::field($existing, $phone) => self::message($existing)]);
    }

    /** For edits: the phone / email may not be changed to another lead's. */
    public static function guardUpdate(Lead $lead, array $validated): void
    {
        $phone = array_key_exists('phone', $validated) ? $validated['phone'] : null;
        $email = array_key_exists('email', $validated) ? $validated['email'] : null;
        $phone = Lead::phoneKey($phone) !== Lead::phoneKey($lead->phone) ? $phone : null;
        $email = self::emailKey($email) !== self::emailKey($lead->email) ? $email : null;
        if ($existing = self::find($phone, $email, $lead->id)) {
            self::refuse($existing, $phone);
        }
    }

    /**
     * Groups of leads that share a phone (last 10 digits) or an email. Each
     * group is a list of leads, oldest first.
     *
     * @return Collection<int, Collection<int, Lead>>
     */
    public static function groups(): Collection
    {
        $rows = Lead::query()->where(fn ($q) => $q->whereNotNull('phone')->orWhereNotNull('email'))
            ->get(['id', 'phone', 'email']);

        // Union-find over shared phone keys and emails.
        $parent = [];
        $findRoot = function (int $id) use (&$parent, &$findRoot): int {
            return ($parent[$id] ?? $id) === $id ? $id : ($parent[$id] = $findRoot($parent[$id]));
        };
        $owner = [];
        foreach ($rows as $row) {
            $parent[$row->id] ??= $row->id;
            foreach (array_filter(['p:' . Lead::phoneKey($row->phone), 'e:' . self::emailKey($row->email)], fn ($k) => strlen($k) > 2) as $k) {
                if (isset($owner[$k])) {
                    $a = $findRoot($row->id);
                    $b = $findRoot($owner[$k]);
                    if ($a !== $b) {
                        $parent[max($a, $b)] = min($a, $b);
                    }
                } else {
                    $owner[$k] = $row->id;
                }
            }
        }

        $byRoot = [];
        foreach ($rows as $row) {
            $byRoot[$findRoot($row->id)][] = $row->id;
        }
        $groups = array_values(array_filter($byRoot, fn ($ids) => count($ids) > 1));
        if (! $groups) {
            return collect();
        }

        $leads = Lead::with(['assignedTo:id,name', 'nikahProfile:id,verification_status,payment_status'])
            ->whereIn('id', array_merge(...$groups))->get()->keyBy('id');

        return collect($groups)
            ->map(fn ($ids) => collect($ids)->sort()->map(fn ($id) => $leads[$id])->values())
            ->sortByDesc(fn ($g) => $g->max('id'))
            ->values();
    }

    // The lead to keep by default: the one furthest along (a profile, then
    // the status order), then the oldest.
    public static function suggestedKeeper(Collection $group): Lead
    {
        $order = array_flip(array_keys(Lead::STATUSES));
        $order['closed'] = -1; // a closed lead is never "furthest along"
        $profiles = NikahProfile::whereIn('id', $group->pluck('nikah_profile_id')->filter()->all())
            ->get(['id', 'verification_status', 'payment_status'])->keyBy('id');
        $verified = fn ($l) => (int) (($profiles[$l->nikah_profile_id]->verification_status ?? null) === 'verified');
        $paid = fn ($l) => ['confirmed' => 2, 'submitted' => 1][$profiles[$l->nikah_profile_id]->payment_status ?? ''] ?? 0;

        return $group->sortBy([
            fn ($a, $b) => $verified($b) <=> $verified($a),
            fn ($a, $b) => $paid($b) <=> $paid($a),
            fn ($a, $b) => (int) (bool) $b->nikah_profile_id <=> (int) (bool) $a->nikah_profile_id,
            fn ($a, $b) => ($order[$b->status] ?? -1) <=> ($order[$a->status] ?? -1),
            fn ($a, $b) => $a->id <=> $b->id,
        ])->first();
    }

    /**
     * Moves everything of $other onto $keep and closes $other as a duplicate.
     * Returns why it may not, else null.
     */
    public static function merge(Lead $keep, Lead $other, User $by): ?string
    {
        if ($keep->id === $other->id) {
            return __('db.Pick two different leads.');
        }
        self::$lastNote = null;
        // Two profiles (29 Dec 2026): the verified one stays, the pending one
        // is joined into it (ProfileMerge) and the kept lead gets the verified one.
        $profilePlan = null;
        if ($keep->nikah_profile_id && $other->nikah_profile_id && (int) $keep->nikah_profile_id !== (int) $other->nikah_profile_id) {
            $a = NikahProfile::with('user')->find($keep->nikah_profile_id);
            $b = NikahProfile::with('user')->find($other->nikah_profile_id);
            if ($a && $b) {
                $profilePlan = ProfileMerge::plan($a, $b);
                if (is_string($profilePlan)) {
                    return $profilePlan;
                }
            }
        }

        DB::transaction(function () use ($keep, $other, $by, $profilePlan) {
            if (is_array($profilePlan)) {
                [$keepProfile, $dupeProfile] = $profilePlan;
                self::$lastNote = ProfileMerge::merge($keepProfile, $dupeProfile, $by);
                // ProfileMerge pointed both leads at the verified profile.
                $keep->forceFill(['nikah_profile_id' => $keepProfile->id])->saveQuietly();
                $other->nikah_profile_id = null;
            }
            foreach (self::MOVE_TABLES as $table) {
                if (\Illuminate\Support\Facades\Schema::hasTable($table) && \Illuminate\Support\Facades\Schema::hasColumn($table, 'lead_id')) {
                    DB::table($table)->where('lead_id', $other->id)->update(['lead_id' => $keep->id]);
                }
            }
            // Shortlist: one row per profile per lead.
            $have = DB::table('lead_shortlist_items')->where('lead_id', $keep->id)->pluck('nikah_profile_id')->all();
            DB::table('lead_shortlist_items')->where('lead_id', $other->id)->whereNotIn('nikah_profile_id', $have ?: [0])->update(['lead_id' => $keep->id]);
            // Requirements: one per lead; the kept lead's own stays.
            if (! DB::table('matchmaking_requirements')->where('lead_id', $keep->id)->exists()) {
                DB::table('matchmaking_requirements')->where('lead_id', $other->id)->update(['lead_id' => $keep->id]);
            }

            // Empty fields of the kept lead are filled from the other one.
            $fill = [];
            foreach (['phone', 'email', 'gender', 'city', 'looking_for', 'nikah_profile_id', 'meta_lead_id', 'nikah_package_id', 'next_follow_up_at'] as $f) {
                if (blank($keep->{$f}) && filled($other->{$f})) {
                    $fill[$f] = $other->{$f};
                }
            }
            $note = trim((string) $other->notes);
            if ($note !== '' && ! str_contains((string) $keep->notes, $note)) {
                $fill['notes'] = trim(($keep->notes ? $keep->notes . "\n" : '') . "[#{$other->id}] " . $note);
            }

            // The duplicate is closed and its number / email cleared, so it
            // never matches again; what it had is in its timeline line below.
            $otherStatus = $other->status;
            $otherPhone = $other->phone;
            $otherEmail = $other->email;
            $other->forceFill([
                'status' => 'closed',
                'notes' => trim('Duplicate of lead #' . $keep->id . ($other->notes ? "\n" . $other->notes : '')),
                'phone' => null,
                'email' => null,
                'nikah_profile_id' => null,
                'next_follow_up_at' => null,
            ])->saveQuietly();
            if ($fill) {
                $keep->forceFill($fill)->saveQuietly();
            }

            MatchmakingTimelineEvent::create([
                'lead_id' => $keep->id,
                'nikah_profile_id' => $keep->nikah_profile_id,
                'event_type' => 'lead_merged',
                'description' => "Lead #{$other->id} ({$other->name}, " . ($otherPhone ?: $otherEmail ?: '—') . ", was " . Lead::statusLabel($otherStatus) . ") merged into this lead by {$by->name}.",
                'meta' => ['merged_lead_id' => $other->id, 'phone' => $otherPhone, 'email' => $otherEmail, 'by' => $by->id],
                'matchmaker_id' => $by->id,
            ]);
            MatchmakingTimelineEvent::create([
                'lead_id' => $other->id,
                'event_type' => 'lead_merged',
                'description' => "Duplicate: merged into lead #{$keep->id} by {$by->name}.",
                'meta' => ['kept_lead_id' => $keep->id, 'phone' => $otherPhone, 'email' => $otherEmail, 'by' => $by->id],
                'matchmaker_id' => $by->id,
            ]);
        });

        return null;
    }
}
