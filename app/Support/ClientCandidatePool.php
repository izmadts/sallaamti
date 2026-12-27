<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\LeadShortlistItem;
use App\Models\MatchProposal;
use App\Models\NikahInterest;
use App\Models\NikahProfile;
use App\Models\User;
use App\Services\Matchmaking\CompatibilityScorer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

// Owner, 24 Dec 2026: a Nikah Counselor gets no free "Browse" of the whole
// catalogue. A counselor who took a client's money privately could
// otherwise keep picking profiles for them from Browse. Profiles reach a
// counselor only through one of their own clients:
//   - the client is assigned to them and verified by customer service,
//   - the candidate is the opposite gender and matchmakerVisible(),
//   - the candidate fits the client's saved requirements (CompatibilityScorer:
//     no must-have fails, at least one requirement can be checked).
// Shortlisting, proposals and opening a profile all go through this rule.
// Admin and leads.manage holders (senior counselors) are not limited.
class ClientCandidatePool
{
    // Pool scored per request; the newest profiles first. Bounded so one
    // request never scores the whole catalogue.
    public const POOL_LIMIT = 500;

    public static function bypasses(?User $user = null): bool
    {
        $user ??= auth()->user();

        return $user !== null && ($user->hasRole('admin') || $user->can('leads.manage'));
    }

    public static function targetGender(Lead $lead): ?string
    {
        return match ($lead->gender) {
            'male' => 'female',
            'female' => 'male',
            default => null,
        };
    }

    // Why this client has no candidates yet, or null when it can have some.
    // not_verified | no_gender | no_requirements
    public static function blockReason(Lead $lead): ?string
    {
        if (NcClientState::verificationState($lead) !== 'verified') {
            return 'not_verified';
        }
        if (!self::targetGender($lead)) {
            return 'no_gender';
        }
        if (!$lead->requirement || $lead->requirement->items->isEmpty()) {
            return 'no_requirements';
        }

        return null;
    }

    public static function blockMessage(?string $reason): ?string
    {
        return match ($reason) {
            'not_verified' => __('db.This client is not verified yet. Customer service verifies them first; then you can build the shortlist and send proposals.'),
            'no_gender' => __('db.Set this client\'s gender first, so matching profiles can be shown.'),
            'no_requirements' => __('db.Save this client\'s requirements first. Profiles that match them will show here.'),
            'no_client' => __('db.Profiles are shown only inside a client. Open a verified client and add profiles from their Shortlist.'),
            default => null,
        };
    }

    // Opposite gender, visible to counselors. Requirement matching happens
    // in PHP afterwards (the scorer's loose text matching has no SQL form).
    public static function baseQuery(Lead $lead): Builder
    {
        $gender = self::targetGender($lead);

        return NikahProfile::with('user')
            ->matchmakerVisible()
            ->whereHas('user', fn ($q) => $q->where('gender', $gender))
            ->where('id', '!=', (int) $lead->nikah_profile_id);
    }

    // Ranked [profile, result] rows, best match first. $narrow may add
    // extra SQL filters the counselor chose; it can only shrink the pool.
    public static function ranked(Lead $lead, ?callable $narrow = null): Collection
    {
        if (self::blockReason($lead)) {
            return collect();
        }

        $query = self::baseQuery($lead);
        if ($narrow) {
            $narrow($query);
        }

        $pool = $query->latest('created_at')->limit(self::POOL_LIMIT)->get();

        return app(CompatibilityScorer::class)->rank($lead->requirement, $pool);
    }

    // May this candidate be shortlisted / proposed for this client?
    // Already shortlisted candidates stay allowed (requirements may have
    // been edited since).
    public static function allows(Lead $lead, int $profileId): bool
    {
        if (LeadShortlistItem::where('lead_id', $lead->id)->where('nikah_profile_id', $profileId)->exists()) {
            return true;
        }

        if (self::blockReason($lead)) {
            return false;
        }

        $candidate = self::baseQuery($lead)->whereKey($profileId)->first();

        return $candidate !== null
            && app(CompatibilityScorer::class)->score($lead->requirement, $candidate) !== null;
    }

    // May this counselor open this profile at all? Their own client's
    // profile, a candidate already on one of their clients' shortlists or
    // proposals, or a candidate one of their verified clients matches.
    public static function visibleTo(User $user, NikahProfile $profile): bool
    {
        if (self::bypasses($user)) {
            return true;
        }

        if ((int) $profile->created_by === (int) $user->id
            || Lead::where('nikah_profile_id', $profile->id)->where('assigned_to', $user->id)->exists()) {
            return true;
        }

        // Owner, 27 Dec 2026: someone who sent one of my clients an interest
        // (or got one from them) can be opened, so the counselor can tell the
        // family who the proposal is from. Only that person, not free Browse.
        $clientProfileIds = self::clientProfileIds($user);
        if ($clientProfileIds && NikahInterest::where(function ($q) use ($profile, $clientProfileIds) {
            $q->where('sender_profile_id', $profile->id)->whereIn('receiver_profile_id', $clientProfileIds);
        })->orWhere(function ($q) use ($profile, $clientProfileIds) {
            $q->where('receiver_profile_id', $profile->id)->whereIn('sender_profile_id', $clientProfileIds);
        })->exists()) {
            return true;
        }

        $leadIds = Lead::where('assigned_to', $user->id)->pluck('id');
        if ($leadIds->isEmpty()) {
            return false;
        }

        if (LeadShortlistItem::whereIn('lead_id', $leadIds)->where('nikah_profile_id', $profile->id)->exists()
            || MatchProposal::where('candidate_profile_id', $profile->id)
                ->whereHas('batch', fn ($q) => $q->whereIn('lead_id', $leadIds))->exists()) {
            return true;
        }

        if (!NikahProfile::matchmakerVisible()->whereKey($profile->id)->exists()) {
            return false;
        }

        $profile->loadMissing('user');
        $leads = Lead::with(['nikahProfile', 'requirement.items'])
            ->where('assigned_to', $user->id)
            ->where('gender', $profile->user?->gender === 'male' ? 'female' : 'male')
            ->whereNotNull('nikah_profile_id')
            ->get();

        $scorer = app(CompatibilityScorer::class);
        foreach ($leads as $lead) {
            if (!self::blockReason($lead) && $scorer->score($lead->requirement, $profile) !== null) {
                return true;
            }
        }

        return false;
    }

    // The profiles a counselor acts for: the profiles of leads assigned to
    // them, and ones they registered, unless that client's lead now sits
    // with another counselor (owner, 27 Dec 2026). Used by the Interests
    // inbox and its accept/decline.
    public static function clientProfileIds(User $user): array
    {
        $own = NikahProfile::where('created_by', $user->id)->pluck('id');
        $movedOn = $own->isEmpty() ? collect() : Lead::whereIn('nikah_profile_id', $own)
            ->whereNotNull('assigned_to')->where('assigned_to', '!=', $user->id)->pluck('nikah_profile_id');

        return $own->diff($movedOn)
            ->merge(Lead::where('assigned_to', $user->id)->whereNotNull('nikah_profile_id')->pluck('nikah_profile_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
