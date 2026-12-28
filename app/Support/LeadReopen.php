<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\LeadReopenRequest;
use App\Models\MatchmakingTimelineEvent;
use App\Models\User;
use Illuminate\Support\Carbon;

// Owner, 27 Dec 2026: a closed lead leaves the counselor's list (Lead::saving).
// When the client gets back in touch on WhatsApp or a call, the counselor
// adds the number again (Add client, website or NC app):
// - the counselor who held that lead gets it back straight away, open again
//   with all its history;
// - any other counselor: a request goes to the admin, who approves it.
// An open lead with the number is still a plain duplicate (LeadGuard).
class LeadReopen
{
    // A plain counselor added a number already on $existing. Returns
    // ['action' => 'reopened'|'requested'|'duplicate', 'lead' => Lead].
    public static function handle(Lead $existing, User $counselor, array $input = []): array
    {
        // LeadGuard::leadWithPhone() loads only a few columns.
        $existing = Lead::find($existing->id) ?? $existing;

        if (! LeadGuard::isClosing($existing->status)) {
            return ['action' => 'duplicate', 'lead' => $existing];
        }

        // Closed but still on someone else (closed before 27 Dec and not yet
        // released): that is still their lead.
        if ($existing->assigned_to && (int) $existing->assigned_to !== (int) $counselor->id) {
            return ['action' => 'duplicate', 'lead' => $existing];
        }

        if (self::heldBy($existing, $counselor)) {
            self::reopenFor($existing, $counselor, $input['next_follow_up_at'] ?? null,
                'The client got back in touch: '.$counselor->name.' reopened this lead (it was theirs before).', $input['notes'] ?? null);

            return ['action' => 'reopened', 'lead' => $existing->fresh()];
        }

        $request = LeadReopenRequest::pending()->where('lead_id', $existing->id)->where('requested_by', $counselor->id)->first()
            ?? new LeadReopenRequest(['lead_id' => $existing->id, 'requested_by' => $counselor->id]);
        $request->fill(['note' => isset($input['notes']) ? mb_substr((string) $input['notes'], 0, 1000) : null, 'state' => 'pending'])->save();

        MatchmakingTimelineEvent::log($existing, $existing->nikahProfile, 'reopen_requested',
            $counselor->name.' says the client got back in touch and asked the admin to reopen this lead for them.');

        return ['action' => 'requested', 'lead' => $existing];
    }

    // Held, created, or asked to close this lead before.
    public static function heldBy(Lead $lead, User $user): bool
    {
        return (int) $lead->assigned_to === (int) $user->id
            || (int) $lead->created_by === (int) $user->id
            || LeadGuard::everHeld($lead, $user)
            || \App\Models\LeadCloseRequest::where('lead_id', $lead->id)->where('requested_by', $user->id)->exists();
    }

    public static function reopenFor(Lead $lead, User $counselor, ?string $nextCall, string $why, ?string $note = null): void
    {
        $next = $nextCall ? Carbon::parse($nextCall) : now()->addDay()->startOfDay();
        if ($next->gt(now()->addDays(LeadGuard::MAX_FOLLOW_UP_DAYS))) {
            $next = now()->addDays(LeadGuard::MAX_FOLLOW_UP_DAYS);
        }

        $lead->forceFill([
            'status' => 'reached',
            'assigned_to' => $counselor->id,
            'follow_up_count' => 0,
            'next_follow_up_at' => $next,
        ])->save();

        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'lead_reopened', $why.(filled($note) ? ' Note: '.trim($note) : ''));

        // Any other counselor's waiting request for it no longer stands.
        LeadReopenRequest::pending()->where('lead_id', $lead->id)->where('requested_by', '!=', $counselor->id)
            ->update(['state' => 'cancelled', 'reviewed_at' => now(), 'review_note' => 'Lead reopened for another counselor.']);
    }

    public static function approve(LeadReopenRequest $request, ?string $note = null): void
    {
        abort_unless($request->state === 'pending', 422, 'This request has already been decided.');
        $lead = $request->lead;
        $counselor = $request->requester;
        abort_unless($lead && $counselor && $counselor->is_active, 422, 'This counselor or lead no longer exists or is inactive.');
        abort_unless(LeadGuard::isClosing($lead->status) && ! $lead->assigned_to, 422, 'This lead is already open: assign it from the lead page instead.');

        $request->update(['state' => 'approved', 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'review_note' => $note]);
        self::reopenFor($lead, $counselor, null,
            'Admin reopened this lead for '.$counselor->name.' (the client got back in touch).'.($note ? ' Note: '.$note : ''), $request->note);
        self::tell($counselor, $request);
    }

    // The counselor hears the answer (owner, 28 Dec 2026). A failing push
    // must never undo the admin's decision.
    private static function tell(?User $counselor, LeadReopenRequest $request): void
    {
        if (! $counselor) {
            return;
        }
        rescue(fn () => $counselor->notify(new \App\Notifications\LeadReopenDecided($request->id)), null, true);
    }

    // The counselor's own requests (web panel and NC app), newest first.
    public static function forCounselor(User $counselor, int $days = 60)
    {
        return LeadReopenRequest::with('lead')
            ->where('requested_by', $counselor->id)
            ->where('created_at', '>=', now()->subDays($days))
            ->latest('id')
            ->limit(100)
            ->get();
    }

    public static function reject(LeadReopenRequest $request, string $note): void
    {
        abort_unless($request->state === 'pending', 422, 'This request has already been decided.');
        $request->update(['state' => 'rejected', 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'review_note' => $note]);
        if ($request->lead) {
            MatchmakingTimelineEvent::log($request->lead, $request->lead->nikahProfile, 'reopen_rejected',
                'Admin did not reopen this lead for '.($request->requester?->name ?? 'the counselor').'. Note: '.$note);
        }
        self::tell($request->requester, $request);
    }

    public static function requestedMessage(Lead $lead): string
    {
        return __('db.This client (lead #:id) was closed earlier. A request to reopen it for you has gone to the admin; it shows in your list once approved.', ['id' => $lead->id]);
    }

    public static function reopenedMessage(): string
    {
        return __('db.This client was closed earlier and is open again on your list, with the old history.');
    }
}
