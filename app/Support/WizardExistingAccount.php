<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\MatchmakingTimelineEvent;
use App\Models\NikahProfile;
use App\Models\User;

// Owner, 29 Dec 2026 (screenshot): a counselor / customer service opening the
// Nikah profile wizard for a lead got "This email or phone number is already
// registered to another account." The client had already made a Sallaamti
// account with that number. Now the wizard uses that account instead: a
// profile it already has is linked to the lead, else the new profile is made
// on it (like Admin > Users > "Create Nikah profile"). Only the lead's own
// number / email counts, and never an account that is the counselor's own.
class WizardExistingAccount
{
    public static function forLead(?Lead $lead): ?User
    {
        if (! $lead) {
            return null;
        }
        $user = null;
        if (filled($lead->phone)) {
            $user = LoginLookup::userWithPhone((string) $lead->phone);
        }
        if (! $user && filled($lead->email)) {
            $user = User::whereRaw('LOWER(email) = ?', [mb_strtolower(trim((string) $lead->email))])->first();
        }
        if ($user && (int) $user->id === (int) auth()->id()) {
            return null;
        }

        return $user;
    }

    // The account the counselor typed is the lead's own one.
    public static function matches(User $user, string $identifier, bool $isEmail): bool
    {
        return $isEmail
            ? filled($user->email) && mb_strtolower($user->email) === mb_strtolower($identifier)
            : LeadGuard::samePhone($user->phone, $identifier);
    }

    // Links the account's existing profile to the lead; the reason it may not, else null.
    public static function linkProfile(Lead $lead, NikahProfile $profile): ?string
    {
        if ((int) $lead->nikah_profile_id === (int) $profile->id) {
            return null;
        }
        // The member's own-profile lead (no counselor yet) gives way (29 Dec 2026).
        Lead::releaseSelfMadeFor($profile, $lead);
        if ($refusal = LeadGuard::linkRefusal($lead, $profile)) {
            return $refusal;
        }
        $lead->update(['nikah_profile_id' => $profile->id, 'status' => Lead::statusForLinkedProfile($profile->id)]);
        MatchmakingTimelineEvent::log($lead, $profile, 'profile_linked', 'The client already had a Sallaamti account with this number; its Nikah profile was linked to this lead.');

        return null;
    }

    // Owner, 29 Dec 2026: "already registered" must also show WHICH entry
    // it is: the account's name, its Nikah profile # and the client (lead)
    // it is on, so the counselor / admin can open it. Null when free.
    public static function duplicate(string $identifier, bool $isEmail, ?int $ignoreUserId = null): ?array
    {
        $user = $isEmail
            ? User::whereRaw('LOWER(email) = ?', [mb_strtolower(trim($identifier))])->first()
            : LoginLookup::userWithPhone($identifier);
        if (! $user || ($ignoreUserId && (int) $user->id === $ignoreUserId)) {
            return null;
        }
        $profile = $user->nikahProfile;
        $lead = $profile ? Lead::with('assignedTo:id,name')->where('nikah_profile_id', $profile->id)->first() : null;
        $viewer = auth()->user();
        $profileUrl = null;
        if ($profile) {
            $profileUrl = $viewer?->can('nikah.view') ? route('admin.nikah.show', $profile) : route('matchmaker.nikah.show', $profile);
        }
        $leadUrl = null;
        if ($lead && $viewer) {
            if ($viewer->can('leads.view') || $viewer->hasRole('admin')) {
                $leadUrl = route('admin.leads.show', $lead);
            } elseif ((int) $lead->assigned_to === (int) $viewer->id) {
                $leadUrl = route('matchmaker.clients.show', $lead);
            }
        }

        $message = $profile
            ? __('db.Already registered: :name (:login), Nikah profile #:id.', ['name' => $user->name, 'login' => $user->email ?: $user->phone, 'id' => $profile->id])
            : __('db.Already registered: :name (:login), no Nikah profile yet.', ['name' => $user->name, 'login' => $user->email ?: $user->phone]);
        if ($lead) {
            $message .= ' ' . __('db.Client of :counselor.', ['counselor' => $lead->assignedTo?->name ?? __('db.Unassigned')]);
        }

        return [
            'message' => $message,
            'user_name' => $user->name,
            'login' => $user->email ?: $user->phone,
            'profile_id' => $profile?->id,
            'profile_url' => $profileUrl,
            'verification_status' => $profile?->verification_status,
            'lead_id' => $lead?->id,
            'lead_url' => $leadUrl,
            'counselor' => $lead?->assignedTo?->name,
        ];
    }

    public static function linkedMessage(NikahProfile $profile): string
    {
        return __('db.This client already had a Sallaamti account with a Nikah profile (#:id). It is now linked to this client.', ['id' => $profile->id]);
    }

    public static function usingAccountMessage(User $user): string
    {
        return __('db.This client already has a Sallaamti account (:login). The profile will be made on that account; no new login is created.', ['login' => $user->email ?: $user->phone]);
    }
}
