<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\MatchmakingTimelineEvent;
use App\Models\NikahProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 29 Dec 2026: two duplicate leads of one person can each have a
// Nikah profile. The verified one is kept (neither verified: the one whose
// fee is further along, else the Keep lead's own), as it is: nothing on it is overwritten. Only its empty fields are
// filled from the pending one, and new free text (about / expectations /
// other preferences) is added under its own. Everything that points at the
// pending profile (photos, interests, shortlists, proposals, requests,
// notes, views, saves) moves to the verified one. The pending profile is
// then switched off and marked "duplicate of #X". Nothing is deleted.
class ProfileMerge
{
    // Never copied from the duplicate: identity, review state and money.
    private const NEVER_COPY = [
        'user_id', 'created_by', 'public_token', 'verification_status', 'rejection_reason',
        'is_demo', 'is_active', 'suspended_at', 'suspension_reason', 'visibility',
        'registration_conversion_sent_at', 'matchmaking_opt_in_at', 'last_active_at', 'guardian_verified_at',
        'payment_status', 'payment_amount', 'payment_method', 'payment_reference', 'payment_screenshot',
        'payment_rejection_reason', 'payment_confirmed_at', 'payment_conversion_sent_at', 'payment_conversion_browser_at',
        'meta_attribution', 'payment_deadline_at', 'payment_deadline_passed_at', 'payment_deadline_extensions_used',
        'fee_waived', 'fee_waived_by', 'fee_waived_reason', 'age',
    ];

    // Free text: the duplicate's text is added under the kept one when it says something new.
    private const APPEND_TEXT = ['about', 'expectations', 'pref_other'];

    // [table, column, the other column of a unique pair or null]
    private const MOVES = [
        ['leads', 'nikah_profile_id', null],
        ['matchmaking_requirements', 'nikah_profile_id', null],
        ['matchmaking_timeline_events', 'nikah_profile_id', null],
        ['nikah_contact_requests', 'nikah_profile_id', null],
        ['nikah_moderation_notes', 'nikah_profile_id', null],
        ['nikah_photos', 'nikah_profile_id', null],
        ['nikah_profile_shares', 'nikah_profile_id', null],
        ['proposal_batches', 'nikah_profile_id', null],
        ['nikah_reports', 'reported_profile_id', null],
        ['nikah_reports', 'reporter_profile_id', null],
        ['lead_shortlist_items', 'nikah_profile_id', 'lead_id'],
        ['match_proposals', 'candidate_profile_id', 'proposal_batch_id'],
        ['nikah_interests', 'sender_profile_id', 'receiver_profile_id'],
        ['nikah_interests', 'receiver_profile_id', 'sender_profile_id'],
        ['nikah_blocks', 'blocker_profile_id', 'blocked_profile_id'],
        ['nikah_blocks', 'blocked_profile_id', 'blocker_profile_id'],
        ['nikah_profile_views', 'viewer_profile_id', 'viewed_profile_id'],
        ['nikah_profile_views', 'viewed_profile_id', 'viewer_profile_id'],
        ['nikah_saved_profiles', 'nikah_profile_id', 'saved_profile_id'],
        ['nikah_saved_profiles', 'saved_profile_id', 'nikah_profile_id'],
    ];

    /**
     * Which profile stays: [keep, duplicate], or the reason it can't be merged.
     *
     * @return array{0: NikahProfile, 1: NikahProfile}|string
     */
    public static function plan(NikahProfile $a, NikahProfile $b): array|string
    {
        $av = $a->verification_status === 'verified';
        $bv = $b->verification_status === 'verified';
        if ($av && $bv) {
            return __('db.Both Nikah profiles (#:a and #:b) are verified. These are likely two different people, so they are not merged.', ['a' => $a->id, 'b' => $b->id]);
        }
        $ga = $a->user?->gender;
        $gb = $b->user?->gender;
        if ($ga && $gb && $ga !== $gb) {
            return __('db.Nikah profiles #:a and #:b are of different genders, so they are two different people.', ['a' => $a->id, 'b' => $b->id]);
        }
        if ($av || $bv) {
            return $av ? [$a, $b] : [$b, $a];
        }

        // Neither verified yet (owner, 29 Dec 2026): the one whose fee is
        // further along stays (confirmed, then submitted); a tie keeps $a,
        // the profile of the lead the admin marked Keep.
        $rank = fn (NikahProfile $p) => ['confirmed' => 2, 'submitted' => 1][$p->payment_status] ?? 0;

        return $rank($b) > $rank($a) ? [$b, $a] : [$a, $b];
    }

    /** Moves the duplicate onto the kept profile. Returns a note for the admin (e.g. a payment to check), or null. */
    public static function merge(NikahProfile $keep, NikahProfile $dupe, User $by): ?string
    {
        return DB::transaction(function () use ($keep, $dupe, $by) {
            // 1. Empty fields of the kept profile filled; new free text added.
            $fill = [];
            $filled = [];
            foreach (array_diff($keep->getFillable(), self::NEVER_COPY) as $field) {
                $mine = $keep->getRawOriginal($field);
                $theirs = $dupe->getRawOriginal($field);
                if (blank($theirs)) {
                    continue;
                }
                if (blank($mine)) {
                    $fill[$field] = $theirs;
                    $filled[] = $field;
                } elseif (in_array($field, self::APPEND_TEXT, true) && ! str_contains((string) $mine, trim((string) $theirs))) {
                    $fill[$field] = rtrim((string) $mine) . "\n\n" . trim((string) $theirs);
                    $filled[] = $field;
                }
            }
            if ($fill) {
                DB::table('nikah_profiles')->where('id', $keep->id)->update($fill + ['updated_at' => now()]);
            }

            // 2. Everything pointing at the duplicate moves over (pairs that would repeat stay behind).
            foreach (self::MOVES as [$table, $column, $pair]) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                    continue;
                }
                $q = DB::table($table)->where($column, $dupe->id);
                if ($pair) {
                    $taken = DB::table($table)->where($column, $keep->id)->pluck($pair)->all();
                    $q->whereNotIn($pair, array_merge($taken, [$keep->id]));
                }
                $q->update([$column => $keep->id]);
            }
            // Only one primary photo.
            if (Schema::hasColumn('nikah_photos', 'is_primary')
                && DB::table('nikah_photos')->where('nikah_profile_id', $keep->id)->where('is_primary', true)->count() > 1) {
                $first = DB::table('nikah_photos')->where('nikah_profile_id', $keep->id)->where('is_primary', true)->orderBy('id')->value('id');
                DB::table('nikah_photos')->where('nikah_profile_id', $keep->id)->where('is_primary', true)->where('id', '!=', $first)->update(['is_primary' => false]);
            }

            // 3. The duplicate is switched off, with the reason the member sees.
            $login = $keep->user?->phone ? substr($keep->user->phone, 0, 4) . '•••' . substr($keep->user->phone, -4) : ($keep->user?->email ?: null);
            DB::table('nikah_profiles')->where('id', $dupe->id)->update([
                'is_active' => false,
                'verification_status' => 'rejected',
                'rejection_reason' => 'Duplicate profile: your details were joined to your ' . ($keep->verification_status === 'verified' ? 'verified ' : '') . 'profile #' . $keep->id . ($login ? ' (log in with ' . $login . ')' : '') . '.',
                'updated_at' => now(),
            ]);

            // 4. A payment on the duplicate is left for the admin to check (refund?).
            $note = null;
            if (in_array($dupe->payment_status, ['submitted', 'confirmed'], true)) {
                $note = __('db.Profile #:id has a verification payment (:status, Rs :amount, TID :tid). The kept profile #:keep has its own: check whether to refund it.', [
                    'id' => $dupe->id, 'status' => $dupe->payment_status, 'amount' => number_format((float) $dupe->payment_amount), 'tid' => $dupe->payment_reference ?: '—', 'keep' => $keep->id,
                ]);
            }

            $leadId = Lead::where('nikah_profile_id', $keep->id)->value('id');
            if ($leadId) {
                MatchmakingTimelineEvent::create([
                    'lead_id' => $leadId,
                    'nikah_profile_id' => $keep->id,
                    'event_type' => 'profile_merged',
                    'description' => "Duplicate Nikah profile #{$dupe->id} (" . ($dupe->user?->name ?? '—') . ") joined to this profile by {$by->name}."
                        . ($filled ? ' Filled / added: ' . implode(', ', $filled) . '.' : ' Nothing new on it.')
                        . ($note ? ' ' . $note : ''),
                    'meta' => ['merged_profile_id' => $dupe->id, 'filled' => $filled, 'by' => $by->id],
                    'matchmaker_id' => $by->id,
                ]);
            }

            return $note;
        });
    }
}
