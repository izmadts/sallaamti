<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\LeadCloseRequest;
use App\Models\LeadReopenRequest;
use App\Models\LeadStatusChange;
use App\Models\MatchmakingTimelineEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

// Owner, 30 Dec 2026: leads whose number has no WhatsApp: the ones that
// are No WhatsApp now, and closed leads that were No WhatsApp (or were
// closed with a reason that says so). Admin > Leads > No WhatsApp queue
// lists them; the admin ticks some and gives them to a CR / NC, who calls.
// A closed one opens again as No WhatsApp, with its old history.
class NoWhatsappQueue
{
    public const MAX_BATCH = 100;

    // $part: 'all', 'closed' (closed, and so unassigned) or 'open' (No WhatsApp now).
    public static function query(string $part = 'all'): Builder
    {
        $query = Lead::query();

        // Owner, 31 Dec 2026: only leads a plain Nikah Counselor closed. Closed
        // by the admin or a CR (customer service) = closed for good.
        $byNc = self::plainCounselorIds();
        $closed = function (Builder $q) use ($byNc) {
            $q->whereIn('status', Lead::INACTIVE_STATUSES);
            if (Lead::tracksClosers()) {
                $q->whereIn('closed_by', $byNc ?: [0]);
            }
            $q->where(function (Builder $w) {
                $w->whereIn('id', LeadStatusChange::query()->select('lead_id')->where('to_status', 'no_whatsapp'))
                    ->orWhereIn('id', LeadCloseRequest::query()->select('lead_id')
                        ->where(fn ($c) => $c->where('from_status', 'no_whatsapp')->orWhere('reason', 'like', '%whatsapp%')))
                    // Old leads from before the status history: the timeline line
                    // "Status changed to No WhatsApp." or a close reason.
                    ->orWhereIn('id', MatchmakingTimelineEvent::query()->select('lead_id')->whereNotNull('lead_id')
                        ->whereIn('event_type', ['status_changed', 'close_requested'])
                        ->where('description', 'like', '%whatsapp%'));
            });
        };

        if ($part === 'closed') {
            return $query->where($closed);
        }
        if ($part === 'open') {
            return $query->where('status', 'no_whatsapp');
        }

        return $query->where(fn (Builder $q) => $q->where('status', 'no_whatsapp')->orWhere($closed));
    }

    // Nikah Counselors who are not admin, office staff (leads.manage) or CR.
    // Worked out once per request (once() is cleared between requests / tests).
    public static function plainCounselorIds(): array
    {
        return once(fn () => User::role(['matchmaker', 'matchmaker_trainee'])->with(['roles', 'permissions'])->get()
            ->reject(fn (User $u) => $u->hasRole('admin') || CustomerService::isCsr($u)
                || (bool) rescue(fn () => $u->checkPermissionTo('leads.manage'), false, false))
            ->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    // Closed No WhatsApp leads nobody has yet: the sidebar badge.
    public static function waitingCount(): int
    {
        return (int) rescue(fn () => self::query('closed')->whereNull('assigned_to')->count(), 0, false);
    }

    // CRs and NCs who can take leads, with how many open leads they hold.
    public static function counselors()
    {
        $users = User::role(['matchmaker', 'matchmaker_trainee'])->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $open = Lead::whereIn('assigned_to', $users->pluck('id'))->whereNotIn('status', Lead::INACTIVE_STATUSES)
            ->selectRaw('assigned_to, COUNT(*) as n')->groupBy('assigned_to')->pluck('n', 'assigned_to');

        return $users->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'is_cr' => CustomerService::isCsr($u),
            'open_leads' => (int) ($open[$u->id] ?? 0),
        ]);
    }

    // Gives the chosen queue leads to $counselor. Returns
    // ['given' => n, 'skipped' => n, 'reason' => ?string].
    public static function assign(array $leadIds, User $counselor): array
    {
        $stage = MatchmakerStageAccess::stageFor($counselor);
        abort_unless($counselor->is_active && $stage !== null, 422, 'This person cannot take leads: they need the Nikah Counselor (or trainee) role and an active account.');

        $leads = self::query('all')->whereIn('id', $leadIds)->with('createdBy')->get();
        $asked = count(array_unique($leadIds));

        // A lead a counselor added for themselves stays theirs while it is open
        // (same rule as Admin Leads bulk assign). A closed one can move.
        $leads = $leads->reject(fn (Lead $l) => ! LeadGuard::isClosing($l->status) && self::lockedToCreator($l, $counselor));

        $cap = MatchmakerStageAccess::leadCapFor($stage);
        $reason = null;
        if ($cap !== null) {
            $held = Lead::where('assigned_to', $counselor->id)->whereNotIn('status', Lead::INACTIVE_STATUSES)->count();
            $room = max(0, $cap - $held);
            if ($leads->count() > $room) {
                $reason = "{$counselor->name} can hold {$cap} open leads ({$held} now).";
            }
            $leads = $leads->take($room);
        }

        $admin = auth()->user();
        $tomorrow = now()->addDay()->setTime(10, 0);
        foreach ($leads as $lead) {
            $wasClosed = LeadGuard::isClosing($lead->status);
            $lead->forceFill([
                'status' => 'no_whatsapp',
                'assigned_to' => $counselor->id,
                'follow_up_count' => 0,
                'next_follow_up_at' => $lead->next_follow_up_at ?? $tomorrow,
            ])->save();

            // A waiting close / reopen request no longer stands.
            LeadGuard::settleOpenRequest($lead, 'no_whatsapp');
            LeadReopenRequest::pending()->where('lead_id', $lead->id)
                ->update(['state' => 'cancelled', 'reviewed_by' => $admin?->id, 'reviewed_at' => now(), 'review_note' => 'Given from the No WhatsApp queue.']);

            MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, $wasClosed ? 'lead_reopened' : 'status_changed',
                ($wasClosed ? 'Opened again from the No WhatsApp queue' : 'Given from the No WhatsApp queue')
                .' and assigned to '.$counselor->name.' by '.($admin?->name ?? 'the admin').'. The number has no WhatsApp: call it.');
        }

        if ($leads->isNotEmpty()) {
            rescue(fn () => $counselor->notify(new \App\Notifications\LeadsBatchAssigned(
                $leads->pluck('city')->filter()->unique()->implode(', ') ?: 'No WhatsApp',
                $leads->count()
            )), null, true);
        }

        if (! $reason && $leads->count() < $asked) {
            $reason = 'Some leads were skipped: added by a counselor for themselves (they stay theirs), or no longer in the queue.';
        }

        return ['given' => $leads->count(), 'skipped' => max(0, $asked - $leads->count()), 'reason' => $reason];
    }

    private static function lockedToCreator(Lead $lead, User $counselor): bool
    {
        $creator = $lead->createdBy;
        if (! $creator || (int) $creator->id === (int) $counselor->id || auth()->user()?->hasRole('super_admin')) {
            return false;
        }

        return ! $creator->hasRole('admin') && ! $creator->can('leads.manage');
    }
}
