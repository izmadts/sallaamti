<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\LeadCloseRequest;
use App\Models\MatchmakingTimelineEvent;
use App\Models\NikahProfile;
use App\Models\User;
use Illuminate\Validation\ValidationException;

// Owner, 25 Dec 2026: "ma chahta hon NC koi fraud na kar paye". The rules a
// Nikah Counselor works under, in one place, used by the NC web panel, the NC
// app API and the admin leads page:
//
// - Closing a lead (Closed / Not Interested / Wrong Number) needs the admin's
//   approval with a reason. Taking the fee privately and then closing the
//   lead is the fraud this stops. Until the admin decides, the lead stays.
// - The next call can be set at most 30 days ahead, so a lead cannot be
//   parked out of sight with a far-away date.
// - A Nikah profile can be linked to a lead only when it is the same person
//   (phone or email matches) or the counselor registered it. Linking a
//   verified stranger's profile would mark the lead Verified.
// - A new lead whose phone is already on another lead is refused (no second
//   copy of the same client with the number written another way).
//
// "Trusted" = the admin role, or leads.manage staff on a lead that is neither
// assigned to nor created by themselves: a senior counselor closing their own lead goes
// through the admin like everyone else.
class LeadGuard
{
    public const CLOSING_STATUSES = ['closed', 'not_interested', 'number_not_valid'];

    public const MAX_FOLLOW_UP_DAYS = 30;

    // Owner, 25 Dec 2026: 3 follow-ups per lead (each new next-call date
    // counts); reset when the lead reaches one of these stages.
    public const MAX_FOLLOW_UPS = 3;

    public const PROGRESS_STATUSES = ['account_registered', 'pending_payment', 'verified'];

    // From this NC app build on, the app asks for a reason itself. Older
    // builds have no reason field, so their close still becomes a request.
    public const CLOSE_REASON_FROM_BUILD = 28;

    public static function trusted(?Lead $lead = null, ?User $user = null): bool
    {
        $user ??= auth()->user();
        if (!$user) {
            return false;
        }
        if ($user->hasRole('admin')) {
            return true;
        }

        if (!$user->can('leads.manage')) {
            return false;
        }
        if (!$lead) {
            return true;
        }
        if ((int) $lead->assigned_to === (int) $user->id || (int) $lead->created_by === (int) $user->id) {
            return false;
        }

        // Owner, 25 Dec 2026: a lead that was ever theirs stays their own, so
        // they can't hand it to someone else and then close it themselves.
        return !self::everHeld($lead, $user);
    }

    public static function everHeld(Lead $lead, User $user): bool
    {
        return $lead->heldByCache[$user->id] ??= MatchmakingTimelineEvent::where('lead_id', $lead->id)
            ->where('event_type', 'assignment_changed')
            ->where(fn ($q) => $q->where('meta->from', $user->id)->orWhere('meta->to', $user->id))
            ->exists();
    }

    // 0345•••4567: a counselor sees the number like this and contacts the
    // client through the Call / WhatsApp buttons, so every contact is logged.
    public static function maskPhone(?string $phone): ?string
    {
        if (blank($phone)) {
            return $phone;
        }
        $digits = preg_replace('/\D+/', '', $phone);
        // 923151234844 / 00923151234844 → 03151234844, the way people read it.
        $digits = preg_replace('/^(00)?92(3\d{9})$/', '0$2', $digits);

        return strlen($digits) > 7 ? substr($digits, 0, 4) . '•••' . substr($digits, -4) : '•••' . substr($digits, -3);
    }

    public static function phoneForViewer(Lead $lead): ?string
    {
        // Customer service (CSR) is office staff: she calls clients to verify
        // them, so she sees the full number (owner, 25 Dec 2026 audit CS3).
        // Only the phone: closing/identity locks still follow trusted().
        return self::trusted($lead) || CustomerService::isCsr(auth()->user()) ? $lead->phone : self::maskPhone($lead->phone);
    }

    public static function isClosing(?string $status): bool
    {
        return in_array($status, self::CLOSING_STATUSES, true);
    }

    // Asks for the admin's approval instead of closing. Returns the request.
    // One open request per lead: a second one replaces the first's details.
    public static function requestClose(Lead $lead, string $toStatus, ?string $reason): LeadCloseRequest
    {
        $reason = trim((string) $reason);
        if ($reason === '') {
            $reason = '(No reason given: sent from an older app version.)';
        }

        $request = LeadCloseRequest::pending()->where('lead_id', $lead->id)->first() ?? new LeadCloseRequest(['lead_id' => $lead->id]);
        $request->fill([
            'requested_by' => auth()->id(),
            'from_status' => $lead->status,
            'to_status' => $toStatus,
            'reason' => mb_substr($reason, 0, 1000),
            'state' => 'pending',
        ])->save();

        // Off "Calls Due" and the daily reminder while the admin decides; a
        // rejection puts the next call back on tomorrow (reject()).
        if ($lead->next_follow_up_at) {
            $lead->update(['next_follow_up_at' => null]);
        }

        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'close_requested',
            'Asked the admin to close this lead as ' . Lead::statusLabel($toStatus) . '. Reason: ' . $request->reason);

        return $request;
    }

    // After a status change was saved: an open close request no longer
    // stands. Closed directly by trusted staff = approved; moved on to
    // another status = cancelled.
    public static function settleOpenRequest(Lead $lead, string $newStatus): void
    {
        $open = LeadCloseRequest::pending()->where('lead_id', $lead->id)->first();
        if (!$open) {
            return;
        }

        if (self::isClosing($newStatus)) {
            $open->update(['state' => 'approved', 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'review_note' => 'Closed directly by staff.']);

            return;
        }

        $open->update(['state' => 'cancelled', 'reviewed_at' => now(), 'review_note' => 'Cancelled: the status was changed instead.']);
        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'close_request_cancelled', 'Close request cancelled (status changed instead).');
    }

    // A new next-call date is being saved. Counts it; a counselor past the
    // limit cannot add a 4th: the lead goes to the admin as a close request
    // instead (once), and the counselor gets a clear message.
    public static function countFollowUp(Lead $lead, ?string $newStatus = null): void
    {
        if (in_array($newStatus ?? $lead->status, self::PROGRESS_STATUSES, true)) {
            return;
        }

        if (!self::trusted($lead) && $lead->follow_up_count >= self::MAX_FOLLOW_UPS) {
            if (!LeadCloseRequest::pending()->where('lead_id', $lead->id)->exists()) {
                self::requestClose($lead, 'closed', 'Automatic: ' . self::MAX_FOLLOW_UPS . ' follow-ups done and the lead did not move forward.');
            }

            throw ValidationException::withMessages(['next_follow_up_at' => __('db.This lead has had its :max follow-ups. Move it forward (account created or payment), or the admin closes it: a close request has been sent.', ['max' => self::MAX_FOLLOW_UPS])]);
        }

        $lead->follow_up_count = $lead->follow_up_count + 1;
    }

    public const CONTACT_ACTIONS = ['call', 'whatsapp', 'copy'];

    // Someone (counselor, office staff or admin) tapped Call, WhatsApp or
    // copied the number on a lead. Logged with who and when; a New lead
    // becomes Contacted on the first tap (owner, 27 Dec 2026: also from the
    // admin pages, and copying counts). The same tap within 2 minutes is
    // logged once.
    public static function logContact(Lead $lead, string $action): void
    {
        [$type, $text] = match ($action) {
            'whatsapp' => ['contact_whatsapp', 'Opened WhatsApp with the client.'],
            'copy' => ['contact_copy', 'Copied the client\'s phone number.'],
            default => ['contact_call', 'Called the client.'],
        };
        $recent = MatchmakingTimelineEvent::where('lead_id', $lead->id)->where('event_type', $type)
            ->where('matchmaker_id', auth()->id())->where('created_at', '>=', now()->subMinutes(2))->exists();
        if (!$recent) {
            MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, $type, $text);
        }
        // The dialer opens and the app goes to the back: that is work time.
        if ($action === 'call' && auth()->user()) {
            rescue(fn () => NcPresence::callStarted(auth()->user(), $lead->id), null, true);
        }

        if ($lead->status === 'new') {
            $lead->update(['status' => 'reached']);
            MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'status_changed', 'Status changed to ' . Lead::statusLabel('reached') . ' automatically (first call/WhatsApp).');
        }
    }

    public static function approve(LeadCloseRequest $request, ?string $note = null): void
    {
        self::ensureCanReview($request);
        $lead = $request->lead;

        // closed_by = the counselor who asked (owner, 31 Dec 2026: No WhatsApp queue).
        $lead->forceFill(['status' => isset(Lead::RETIRED_STATUSES[$request->to_status]) ? 'closed' : $request->to_status]
            + (Lead::tracksClosers() ? ['closed_by' => $request->requested_by] : []))->save();
        $request->update(['state' => 'approved', 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'review_note' => $note]);

        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'close_approved',
            'Admin approved closing this lead as ' . Lead::statusLabel($request->to_status) . '.' . ($note ? ' Note: ' . $note : ''));
    }

    public static function reject(LeadCloseRequest $request, string $note): void
    {
        self::ensureCanReview($request);
        $lead = $request->lead;

        $request->update(['state' => 'rejected', 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'review_note' => $note]);

        // Back on the call list: the counselor has to follow up again, with
        // a fresh set of follow-ups (the admin chose to keep the lead open).
        $lead->follow_up_count = 0;
        if (!$lead->next_follow_up_at && !in_array($lead->status, Lead::NO_FOLLOW_UP_STATUSES, true)) {
            $lead->next_follow_up_at = now()->addDay()->startOfDay();
        }
        $lead->save();

        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'close_rejected', 'Admin did not approve closing this lead. Note: ' . $note);
    }

    // Nobody approves their own request; only the admin or leads.manage.
    public static function ensureCanReview(LeadCloseRequest $request): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->hasRole('admin') || $user->can('leads.manage')), 403);
        abort_if((int) $request->requested_by === (int) $user->id && !$user->hasRole('admin'), 403, 'You cannot approve your own close request.');
        abort_unless($request->state === 'pending', 422, 'This request has already been decided.');
    }

    public static function followUpRule(?Lead $lead = null): array
    {
        return self::trusted($lead) ? [] : ['before_or_equal:' . now()->addDays(self::MAX_FOLLOW_UP_DAYS)->toDateString()];
    }

    public static function followUpMessage(): string
    {
        return __('db.The next call can be at most :days days ahead.', ['days' => self::MAX_FOLLOW_UP_DAYS]);
    }

    public static function samePhone(?string $a, ?string $b): bool
    {
        if (blank($a) || blank($b)) {
            return false;
        }

        return array_intersect(LoginLookup::phoneVariants($a), LoginLookup::phoneVariants($b)) !== [];
    }

    // Owner, 25 Dec 2026: "Account Created" and "Payment Pending" only once
    // the client really has a profile. Chosen by hand they would also lift
    // the 3 follow-up limit. Office staff (trusted) are not held to it.
    public static function statusesNeedingProfile(Lead $lead): array
    {
        return self::trusted($lead) || $lead->nikah_profile_id ? [] : array_values(array_diff(['account_registered', 'pending_payment'], [$lead->status]));
    }

    public static function checkProfileStatus(Lead $lead, ?string $status, string $bag = 'default'): void
    {
        if ($status && in_array($status, self::statusesNeedingProfile($lead), true)) {
            throw ValidationException::withMessages(['status' => self::profileStatusMessage()])->errorBag($bag);
        }
        // Audit L8 (25 Dec 2026): "Verified" by hand while the profile isn't
        // verified made the lead and the profile disagree.
        if ($status === 'verified' && $lead->status !== 'verified' && !$lead->nikahProfile?->canInteract()) {
            throw ValidationException::withMessages(['status' => __('db.Verified is set by the system once the profile fee is confirmed and the profile is verified.')])->errorBag($bag);
        }
    }

    public static function profileStatusMessage(): string
    {
        return __('db.Register the client first: Account Created and Payment Pending come after their profile is made.');
    }

    // A counselor registers the client with the client's own number from the
    // lead, not their own or someone else's: the office must reach the real
    // client. An email login is fine (the account gets the lead's number).
    public static function registrationRefusal(?Lead $lead, string $identifier, bool $isEmail): ?string
    {
        if (!$lead || $isEmail || blank($lead->phone) || self::trusted($lead) || self::samePhone($lead->phone, $identifier)) {
            return null;
        }

        return __('db.Register the client with their own number from the lead. To use another number, ask the admin to change the lead first.');
    }

    // Once filled, the guardian's number stays as it is for a counselor
    // (the office calls the family on it).
    public static function guardianContactRefusal(Lead $lead, NikahProfile $profile, ?string $new): ?string
    {
        $old = $profile->guardian_contact;
        if (self::trusted($lead) || blank($old) || blank($new) || self::samePhone($old, $new) || trim((string) $old) === trim((string) $new)) {
            return null;
        }

        return __('db.Only the office can change the guardian\'s number. If it is wrong, ask the admin.');
    }

    // Null when the counselor may link this profile to this lead, else why not.
    public static function linkRefusal(Lead $lead, NikahProfile $profile): ?string
    {
        // Trusted staff may also move a profile from one client to another.
        if (self::trusted($lead)) {
            return null;
        }
        $takenBy = Lead::where('nikah_profile_id', $profile->id)->where('id', '!=', $lead->id)->exists();
        if ($takenBy) {
            return __('db.That profile is already linked to another client. Ask your admin if it should be moved to this one.');
        }
        if ((int) $profile->created_by === (int) auth()->id()) {
            return null;
        }

        $user = $profile->user;
        $phones = array_filter([$user?->phone, $profile->guardian_phone ?? null]);
        foreach ($phones as $phone) {
            if ($lead->phone && array_intersect(LoginLookup::phoneVariants($lead->phone), LoginLookup::phoneVariants($phone)) !== []) {
                return null;
            }
        }
        if ($lead->email && $user?->email && strcasecmp(trim($lead->email), trim($user->email)) === 0) {
            return null;
        }

        return __('db.This profile\'s phone and email do not match this client. Ask the admin to link it.');
    }

    // Another lead already has this phone (any spelling)? Returns it.
    public static function leadWithPhone(?string $phone, ?int $exceptId = null): ?Lead
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (strlen($digits) < 10) {
            return null;
        }
        $last10 = substr($digits, -10);

        return Lead::where('phone', 'like', '%' . substr($last10, -4) . '%')
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->get(['id', 'phone', 'assigned_to', 'name'])
            ->first(fn (Lead $l) => str_ends_with(preg_replace('/\D/', '', (string) $l->phone), $last10));
    }

    public static function duplicateLeadMessage(Lead $existing): string
    {
        return __('db.This phone number is already on lead #:id. Ask the admin instead of adding it again.', ['id' => $existing->id]);
    }

    // Close statuses need a reason from the current app/web form.
    public static function reasonRequired(\Illuminate\Http\Request $request): bool
    {
        $build = (int) $request->header('X-App-Build', 0);

        return !$request->expectsJson() || $build === 0 || $build >= self::CLOSE_REASON_FROM_BUILD;
    }

    public static function reasonError(): ValidationException
    {
        return ValidationException::withMessages(['close_reason' => __('db.Write why this lead should be closed (at least 10 letters). The admin reads it before approving.')]);
    }
}
