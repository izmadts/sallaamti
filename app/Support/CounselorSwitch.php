<?php

namespace App\Support;

use App\Models\CounselorChangeRequest;
use App\Models\Lead;
use App\Models\MatchmakingTimelineEvent;
use App\Models\NikahProfile;
use App\Models\User;
use App\Notifications\CounselorChangeDecided;
use App\Notifications\CounselorChangeRequested;
use App\Notifications\MatchmakerClientHired;
use Illuminate\Validation\ValidationException;

/**
 * Owner, 25 Dec 2026: "jo aik bar admin lead NC ko assign kary wo user next NC
 * ko select karny sy pehly admin sy approval lay ... receipt jo bhi upload
 * kary commision usi NC1 ko hi jana chahy".
 *
 * The office counselor of a lead is the counselor the office (admin, lead
 * manager, a counselor's own walk-in, the system) last put on it. A member's
 * own pick in the app or website never makes someone the office counselor.
 * While a lead has one, the member can't move to another counselor (or to
 * self-service) without the admin, and the verified-profile commission goes
 * to the office counselor, whoever uploaded the receipt
 * (Concerns\RecordsCommission).
 */
class CounselorSwitch
{
    /** The member's own lead: the one joined to their profile, or the office lead with their phone (joined now). */
    public static function leadFor(NikahProfile $profile): ?Lead
    {
        return Lead::linkProfile($profile);
    }

    /** The member's lead when a counselor holds it, else null. */
    public static function assignedLeadFor(NikahProfile $profile): ?Lead
    {
        $lead = self::leadFor($profile);

        return $lead && $lead->assigned_to ? $lead : null;
    }

    public static function officeCounselorId(Lead $lead): ?int
    {
        $memberId = (int) ($lead->nikahProfile?->user_id ?? 0);
        $byMember = fn ($by) => $memberId && $by !== null && (int) $by === $memberId;

        $events = MatchmakingTimelineEvent::where('lead_id', $lead->id)
            ->where('event_type', 'assignment_changed')
            ->orderByDesc('id')
            ->get(['id', 'meta']);

        foreach ($events as $event) {
            $meta = (array) $event->meta;
            if (! $byMember($meta['by'] ?? null)) {
                return isset($meta['to']) ? (int) $meta['to'] : null;
            }
        }

        // No office change on record. A lead the member made by choosing a
        // counselor has no office counselor; any other lead had one from the
        // start: whoever held it before the member's first change.
        if ($memberId && (int) $lead->created_by === $memberId) {
            return null;
        }
        if ($events->isNotEmpty()) {
            $first = (array) $events->last()->meta;

            return isset($first['from']) ? (int) $first['from'] : null;
        }

        return $lead->assigned_to ? (int) $lead->assigned_to : null;
    }

    /** True when the member may make this change without the admin. */
    // Owner, 31 Dec 2026: once ANY counselor holds the lead (the office gave
    // it, or the member picked them), the member can't move to someone else
    // or to self-service alone: the admin asks the counselor, then approves
    // or rejects. Free only while nobody holds it, or back to the office
    // counselor.
    public static function memberMayChange(Lead $lead, ?int $toCounselorId): bool
    {
        $current = $lead->assigned_to ? (int) $lead->assigned_to : null;
        if ($current === null || $current === $toCounselorId) {
            return true;
        }

        $office = self::officeCounselorId($lead);

        return $office !== null && $office === $toCounselorId;
    }

    public static function pendingFor(Lead $lead): ?CounselorChangeRequest
    {
        return CounselorChangeRequest::where('lead_id', $lead->id)->pending()->latest('id')->first();
    }

    /**
     * Files the request and stops the call with a 422 the app and website show
     * as a message (older app builds show it too, and never think the switch
     * already happened).
     */
    public static function requestAndStop(Lead $lead, User $member, ?User $to): never
    {
        $same = self::pendingFor($lead);
        if ($same && (int) $same->to_counselor_id === (int) $to?->id) {
            $request = $same;
        } else {
            if ($same) {
                $same->update(['state' => 'cancelled']);
            }
            $request = CounselorChangeRequest::create([
                'lead_id' => $lead->id,
                'member_id' => $member->id,
                'from_counselor_id' => $lead->assigned_to,
                'to_counselor_id' => $to?->id,
                'state' => 'pending',
            ]);
            MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'counselor_change_requested',
                "{$member->name} asked to move from " . ($lead->assignedTo?->name ?? 'their counselor') . ' to ' . ($to?->name ?? 'self-service') . '. Waiting for the admin.');
            self::notify($request);
        }

        throw ValidationException::withMessages([
            'counselor_id' => __('db.Your request is sent to the Sallaamti office. Your counselor changes once the admin approves it; until then :name stays your counselor.', [
                'name' => $lead->assignedTo?->name ?? __('db.your current counselor'),
            ]),
        ])->status(422);
    }

    private static function notify(CounselorChangeRequest $request): void
    {
        $admins = User::role('admin')->get();
        foreach ($admins as $admin) {
            rescue(fn () => $admin->notify(new CounselorChangeRequested($request->id)), null, true);
        }
        if ($request->fromCounselor) {
            rescue(fn () => $request->fromCounselor->notify(new CounselorChangeRequested($request->id, true)), null, true);
        }
    }

    public static function approve(CounselorChangeRequest $request, ?string $note): void
    {
        abort_unless($request->state === 'pending', 422, 'This request was already decided.');
        $lead = $request->lead;
        abort_unless($lead, 404);

        if ($request->to_counselor_id) {
            $to = User::find($request->to_counselor_id);
            abort_unless($to && MatchmakerStageAccess::stageFor($to) !== null, 422, 'That counselor is no longer active. Reject this request and assign the lead yourself.');
        }

        // The admin makes this change, so the new counselor becomes the
        // office counselor (and the one the commission follows).
        $lead->update(['assigned_to' => $request->to_counselor_id]);
        $request->update(['state' => 'approved', 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'review_note' => $note]);
        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'counselor_change_approved',
            'Counselor change approved: ' . ($request->toCounselor?->name ?? 'self-service') . '.' . ($note ? " {$note}" : ''));

        if ($request->toCounselor) {
            rescue(fn () => $request->toCounselor->notify(new MatchmakerClientHired($lead)), null, true);
        }
        if ($request->member) {
            rescue(fn () => $request->member->notify(new CounselorChangeDecided($request->id)), null, true);
        }
    }

    public static function reject(CounselorChangeRequest $request, string $note): void
    {
        abort_unless($request->state === 'pending', 422, 'This request was already decided.');
        $request->update(['state' => 'rejected', 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'review_note' => $note]);
        if ($request->lead) {
            MatchmakingTimelineEvent::log($request->lead, $request->lead->nikahProfile, 'counselor_change_rejected', "Counselor change not approved. {$note}");
        }
        if ($request->member) {
            rescue(fn () => $request->member->notify(new CounselorChangeDecided($request->id)), null, true);
        }
    }
}
