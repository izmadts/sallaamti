<?php

namespace App\Http\Controllers\Api\V1\Matchmaker;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use App\Models\Lead;
use App\Models\LeadShortlistItem;
use App\Models\MatchmakingConsent;
use App\Models\MatchmakingConsentRequest;
use App\Models\MatchmakingRequirement;
use App\Models\MatchmakingTimelineEvent;
use App\Models\MatchProposal;
use App\Models\NikahPackage;
use App\Models\NikahProfile;
use App\Models\ProposalBatch;
use App\Models\User;
use App\Notifications\NewPackagePaymentSubmitted;
use App\Notifications\ProposalBatchAwaitingApproval;
use App\Services\ImageOptimizer;
use App\Services\Matchmaking\ProposalBatchDispatcher;
use App\Support\ClientCandidatePool;
use App\Support\LeadGuard;
use App\Support\LeadIdentityLock;
use App\Support\NcClientState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// JSON mirror of Matchmaker\ClientController (web) — same Lead/model calls,
// same authorizeClient()/canManageTeam() rules, copied rather than shared
// via a trait since they're a handful of small private methods and the two
// controllers otherwise return completely different response shapes
// (redirect+flash vs JSON).
class ClientController extends Controller
{
    // NC app builds from here show New (24 hours) and Late as two chips.
    public const LATE_FROM_BUILD = 33;

    private function canManageTeam(): bool
    {
        return auth()->user()->hasRole('admin') || auth()->user()->can('leads.manage');
    }

    private function baseQuery()
    {
        $query = Lead::with(['assignedTo', 'nikahProfile.user', 'latestCloseRequest']);

        if (!$this->canManageTeam()) {
            $query->where('assigned_to', auth()->id());
        }

        return $query;
    }

    private function authorizeClient(Lead $lead): void
    {
        if ($this->canManageTeam()) {
            return;
        }

        // (int) cast on both sides — see the web ClientController's
        // authorizeClient() for why a strict === here can wrongly 403 an
        // account whose own list still correctly shows the same lead.
        abort_unless((int) $lead->assigned_to === (int) auth()->id(), 403, 'This client is assigned to another Nikah Counselor, so it is hidden from your account for privacy. If this client should be yours, ask your admin to reassign it to you.');
    }

    // Owner, 24 Dec 2026: a plain counselor may only pick candidates that
    // fit this client's requirements (App\Support\ClientCandidatePool).
    private function candidateRefusal(Lead $lead, int $profileId): ?JsonResponse
    {
        if ($this->canManageTeam()) {
            return null;
        }

        $lead->loadMissing(['nikahProfile', 'requirement.items']);
        if (ClientCandidatePool::allows($lead, $profileId)) {
            return null;
        }

        $message = ClientCandidatePool::blockMessage(ClientCandidatePool::blockReason($lead))
            ?? __("db.This profile does not match this client's requirements.");

        return response()->json(['message' => $message], 422);
    }

    public function index(Request $request): JsonResponse
    {
        $canManageTeam = $this->canManageTeam();

        $query = $this->baseQuery();

        // Owner, 29 Dec 2026: New for 24 hours, then Late. Builds before
        // LATE_FROM_BUILD know no 'late' chip, so their 'new' stays every New lead.
        $lateSplit = (int) $request->header('X-App-Build', 0) >= self::LATE_FROM_BUILD;
        if ($request->input('status') === 'late' || ($lateSplit && $request->input('status') === 'new')) {
            \App\Models\Lead::applyStatusFilter($query, [$request->input('status')]);
        } elseif ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($canManageTeam && $request->filled('assigned_to')) {
            $query->where('assigned_to', $request->assigned_to);
        }
        // Same list filters as the web panel's dashboard cards (owner, 24 Dec
        // 2026): calls due today or earlier, registered, batches out.
        if ($request->boolean('due')) {
            $query->whereDate('next_follow_up_at', '<=', now())->whereNotIn('status', \App\Models\Lead::NO_FOLLOW_UP_STATUSES);
        }
        if ($request->boolean('registered')) {
            $query->whereIn('status', \App\Models\Lead::REGISTERED_STATUSES);
        }
        if ($request->boolean('active_batches')) {
            $query->whereHas('proposalBatches', fn ($q) => $q->whereIn('status', ['sent', 'partially_responded']));
        }
        // Owner, 28 Dec 2026: "Aaj mili" (given to the counselor today) and
        // "Aaj badli" (status changed today), Pakistan day.
        if (in_array($request->input('today'), ['assigned', 'changed'], true)) {
            $query->whereBetween($request->input('today') === 'assigned' ? 'assigned_at' : 'status_changed_at', \App\Support\NcWork::dayBounds(\App\Support\NcWork::today()));
        }
        // Owner, 29 Dec 2026: a dashboard number opens its list
        // (?metric=verified&range=this_week, or range=custom&from=&to=).
        $metricFilter = \App\Support\NcStats::applyMetric($query, auth()->user(), $request->input('metric'), $request->input('range'), $request->input('from'), $request->input('to'));
        // Smart search (29 Dec 2026), same as the web panel and admin: any way
        // of typing the number, "1234"/"#1234" as the Profile # (28 Nov 2026),
        // name / email / city. The response shape is unchanged for old builds.
        \App\Support\LeadSearch::apply($query, $request->input('search'));

        // Most urgent call first (overdue, today, upcoming, no date, done),
        // like the web panel; ?sort=newest keeps the old order.
        if ($request->input('sort') === 'newest') {
            $query->orderByDesc('created_at');
        } else {
            $query->orderByFollowUpPriority();
        }

        // One subquery instead of a count per card (listPayload reads it).
        $clients = $query
            ->withCount(['clientMessages as unread_message_count' => fn ($q) => $q->where('sender_id', '!=', auth()->id())->where('is_read', false)])
            // The admin's lead facts (29 Dec 2026, Lead::factsPayload()).
            ->with('createdBy:id,name')
            ->withExists('requirement')
            ->withCount('shortlistItems')
            ->withExists(['proposalBatches as has_sent_batch' => fn ($q) => $q->where('status', 'sent')])
            ->withExists(['proposalBatches as has_matched_proposal' => fn ($q) => $q->whereHas('proposals', fn ($pq) => $pq->where('response', 'interested'))])
            ->paginate(15)->withQueryString();

        $mine = $this->baseQuery();
        $stats = [
            'new' => (clone $mine)->where('status', 'new')->count(),
            'contacted' => (clone $mine)->where('status', 'contacted')->count(),
            'registered' => (clone $mine)->whereIn('status', \App\Models\Lead::REGISTERED_STATUSES)->count(),
            'follow_ups_due' => (clone $mine)->whereDate('next_follow_up_at', '<=', now())->whereNotIn('status', \App\Models\Lead::NO_FOLLOW_UP_STATUSES)->count(),
            'active_batches' => (clone $mine)->whereHas('proposalBatches', fn ($q) => $q->whereIn('status', ['sent', 'partially_responded']))->count(),
            'today_assigned' => (clone $mine)->whereBetween('assigned_at', \App\Support\NcWork::dayBounds(\App\Support\NcWork::today()))->count(),
            'today_changed' => (clone $mine)->whereBetween('status_changed_at', \App\Support\NcWork::dayBounds(\App\Support\NcWork::today()))->count(),
        ];
        // Count on every status chip (29 Dec 2026).
        $stats['by_status'] = (clone $mine)->reorder()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n);
        if ($lateSplit) {
            $stats['by_status'] = collect(\App\Models\Lead::splitLateCount($stats['by_status']->all(), $mine));
            $stats['new'] = $stats['by_status']['new'];
            $stats['late'] = $stats['by_status']['late'];
        }
        $stats['all'] = (int) $stats['by_status']->sum();

        return response()->json([
            'clients' => collect($clients->items())->map(fn ($lead) => $this->listPayload($lead)),
            'current_page' => $clients->currentPage(),
            'last_page' => $clients->lastPage(),
            'total' => $clients->total(),
            'stats' => $stats,
            'can_manage_team' => $canManageTeam,
            'metric_filter' => $metricFilter,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $canManageTeam = $this->canManageTeam();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['nullable', 'in:male,female'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'looking_for' => ['nullable', 'in:self,family_member'],
            'source' => ['required', 'in:facebook,instagram,whatsapp,website,phone,referral,manual,other'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'next_follow_up_at' => ['nullable', 'date'],
            'assigned_to' => [$canManageTeam ? 'nullable' : 'prohibited', 'exists:users,id'],
        ]);

        // Same client again with the number written another way (LeadGuard).
        // Owner, 29 Dec 2026: one lead per person, for everyone (phone / email).
        if ($existing = \App\Support\LeadDuplicates::find($validated['phone'] ?? null, $validated['email'] ?? null)) {
            // A closed lead whose client got back in touch (owner, 27 Dec
            // 2026): theirs before = open again for them; otherwise the admin
            // is asked. Older app builds show the message of a 422.
            $result = \App\Support\LeadReopen::handle($existing, auth()->user(), $validated);
            if ($result['action'] === 'reopened') {
                return response()->json([
                    'client' => $this->detailPayload($result['lead']->fresh(['assignedTo', 'nikahProfile.user'])),
                    'reopened' => true,
                    'message' => \App\Support\LeadReopen::reopenedMessage(),
                ]);
            }
            if ($result['action'] === 'requested') {
                // 28 Dec 2026: the extra key lets the app offer "My reopen
                // requests"; older builds show the first error (phone) only.
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'phone' => \App\Support\LeadReopen::requestedMessage($existing),
                    'reopen_requested' => '1',
                ]);
            }
            // The message names the lead; duplicate_lead_id lets the app open it when it is the NC's own.
            throw \Illuminate\Validation\ValidationException::withMessages([
                \App\Support\LeadDuplicates::field($existing, $validated['phone'] ?? null) => \App\Support\LeadDuplicates::message($existing),
                'duplicate_lead_id' => (string) $existing->id,
            ]);
        }

        $validated['created_by'] = auth()->id();
        $validated['assigned_to'] = ($canManageTeam && !empty($validated['assigned_to'])) ? $validated['assigned_to'] : auth()->id();

        $lead = Lead::create($validated);

        MatchmakingTimelineEvent::log($lead, null, 'lead_received', "Lead received from {$lead->source}.");

        return response()->json(['client' => $this->detailPayload($lead->fresh(['assignedTo', 'nikahProfile.user']))], 201);
    }

    public function show(Lead $lead): JsonResponse
    {
        $this->authorizeClient($lead);
        \App\Models\NcActivityEvent::leadOpened(auth()->user(), $lead->id);

        $lead->load([
            'assignedTo', 'nikahProfile.user',
            'shortlistItems.nikahProfile.user', 'shortlistItems.createdBy',
            'requirement.items',
            'proposalBatches.proposals.candidate.user',
            'proposalBatches.proposals.nikahInterest',
            'timelineEvents.matchmaker',
            'consents.recordedBy', 'consents.revokedBy',
            'consentRequests',
        ]);

        return response()->json(['client' => $this->detailPayload($lead)]);
    }

    public function update(Request $request, Lead $lead): JsonResponse
    {
        \App\Models\Lead::mapRetiredStatus($request);
        $this->authorizeClient($lead);
        LeadGuard::checkProfileStatus($lead, $request->input('status'));
        $canManageTeam = $this->canManageTeam();

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'gender' => ['nullable', 'in:male,female'],
            // Blank means "leave it as-is", never "clear it" — same
            // web-side fix (Matchmaker\ClientController::update()) and same
            // reason: clearing the phone a live progress_link_token is
            // keyed to would silently and permanently lock the client out.
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'looking_for' => ['nullable', 'in:self,family_member'],
            'source' => ['sometimes', 'required', 'in:facebook,instagram,whatsapp,website,phone,referral,manual,other'],
            // 'verified' excluded: customer service verifies, not counselors
            // (owner, 28 Nov 2026); it is set from the profile automatically.
            // An already-verified lead may keep 'verified': the app sends the
            // current status back on every save, and refusing it made every
            // edit of a verified client fail (found 24 Dec 2026).
            'status' => ['sometimes', 'required', 'in:' . implode(',', $this->statusesForForm($lead))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'next_follow_up_at' => ['nullable', 'date', ...LeadGuard::followUpRule($lead)],
            'close_reason' => ['nullable', 'string', 'max:1000'],
            'assigned_to' => [$canManageTeam ? 'nullable' : 'prohibited', 'exists:users,id'],
        ], [
            'next_follow_up_at.before_or_equal' => LeadGuard::followUpMessage(),
        ]);
        unset($validated['close_reason']);

        if (!$canManageTeam || empty($validated['assigned_to'])) {
            unset($validated['assigned_to']);
        }

        if (!$request->filled('phone')) {
            unset($validated['phone']);
        }

        // A counselor's close goes to the admin for approval (LeadGuard);
        // the rest of the form still saves.
        $closeRequested = false;
        if (isset($validated['status']) && $validated['status'] !== $lead->status && LeadGuard::isClosing($validated['status']) && !LeadGuard::trusted($lead)) {
            $reason = trim((string) $request->input('close_reason'));
            if (LeadGuard::reasonRequired($request) && mb_strlen($reason) < 10) {
                throw LeadGuard::reasonError();
            }
            LeadGuard::requestClose($lead, $validated['status'], $reason);
            unset($validated['status'], $validated['next_follow_up_at']);
            $closeRequested = true;
        }

        // Name, phone, email and source: a plain counselor can only fill an
        // empty one (App\Support\LeadIdentityLock); every change is logged.
        [$validated, $identityChanges] = LeadIdentityLock::apply($lead, $validated);
        \App\Support\LeadDuplicates::guardUpdate($lead, $validated);

        if (!empty($validated['next_follow_up_at']) && $validated['next_follow_up_at'] !== $lead->next_follow_up_at?->toDateString()) {
            LeadGuard::countFollowUp($lead, $validated['status'] ?? null);
        }

        $reassigned = isset($validated['assigned_to']) && $validated['assigned_to'] != $lead->assigned_to;
        $statusChanged = isset($validated['status']) && $lead->status !== $validated['status'];
        $lead->update($validated);
        LeadIdentityLock::log($lead, $identityChanges);

        if ($reassigned) {
            MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'reassigned', 'Client reassigned to ' . ($lead->assignedTo?->name ?? 'a different matchmaker') . '.');
        }

        if ($statusChanged) {
            MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'status_changed', 'Status changed to ' . \App\Models\Lead::statusLabel($validated['status']) . '.');
            LeadGuard::settleOpenRequest($lead, $validated['status']);
        }

        return response()->json(array_filter([
            'client' => $this->detailPayload($lead->fresh(['assignedTo', 'nikahProfile.user'])),
            'message' => $closeRequested ? __('db.Close request sent to the admin. The lead stays open until it is approved.') : null,
        ]));
    }

    // Statuses a counselor may pick for this lead: everything except
    // 'verified', unless the lead already is (or they manage the team).
    private function statusesForForm(Lead $lead): array
    {
        if ($this->canManageTeam() || $lead->status === 'verified') {
            return \App\Models\Lead::statusKeys();
        }

        return array_values(array_diff(\App\Models\Lead::statusKeys(), ['verified']));
    }

    // "Call done? Update": new status + the next call date (+ a note) in one
    // step, same rules as the web panel's Matchmaker\ClientController::
    // quickUpdate(). A closing status (Closed / Not Interested / Wrong
    // Number / Verified) clears the date instead.
    public function quickUpdate(Request $request, Lead $lead): JsonResponse
    {
        \App\Models\Lead::mapRetiredStatus($request);
        $this->authorizeClient($lead);
        LeadGuard::checkProfileStatus($lead, $request->input('status'));

        $closing = in_array($request->input('status'), \App\Models\Lead::NO_FOLLOW_UP_STATUSES, true);

        $validated = $request->validate([
            'status' => ['required', 'in:' . implode(',', $this->statusesForForm($lead))],
            'next_follow_up_at' => [$closing ? 'nullable' : 'required', 'date', 'after:today', ...LeadGuard::followUpRule($lead)],
            'call_note' => ['nullable', 'string', 'max:500'],
            'close_reason' => ['nullable', 'string', 'max:1000'],
        ], [
            'next_follow_up_at.required' => __('db.Pick the date of the next call (or choose Closed).'),
            'next_follow_up_at.after' => __('db.The next call date must be after today.'),
            'next_follow_up_at.before_or_equal' => LeadGuard::followUpMessage(),
        ]);

        // A counselor cannot close a lead alone: it becomes a request the
        // admin approves after reading the reason (LeadGuard).
        if ($validated['status'] !== $lead->status && LeadGuard::isClosing($validated['status']) && !LeadGuard::trusted($lead)) {
            $reason = trim((string) ($validated['close_reason'] ?? ''));
            if (LeadGuard::reasonRequired($request) && mb_strlen($reason) < 10) {
                throw LeadGuard::reasonError();
            }
            LeadGuard::requestClose($lead, $validated['status'], $reason);
            if (!empty($validated['call_note'])) {
                MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'call_logged', 'Call logged. Note: ' . $validated['call_note']);
            }

            return response()->json([
                'message' => __('db.Close request sent to the admin. The lead stays open until it is approved.'),
                'close_requested' => true,
                'client' => $this->listPayload($lead->fresh(['assignedTo', 'nikahProfile.user'])),
            ]);
        }

        $oldStatus = $lead->status;
        if (!$closing) {
            LeadGuard::countFollowUp($lead, $validated['status']);
        }
        $lead->update([
            'status' => $validated['status'],
            'next_follow_up_at' => $closing ? null : $validated['next_follow_up_at'],
        ]);

        $parts = [];
        if ($oldStatus !== $validated['status']) {
            $parts[] = 'Status changed to ' . \App\Models\Lead::statusLabel($validated['status']) . '.';
        }
        if (!$closing) {
            $parts[] = 'Next call: ' . $lead->next_follow_up_at->format('d M Y') . '.';
        }
        if (!empty($validated['call_note'])) {
            $parts[] = 'Note: ' . $validated['call_note'];
        }
        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, $oldStatus !== $validated['status'] ? 'status_changed' : 'call_logged', 'Call logged. ' . implode(' ', $parts));
        if ($oldStatus !== $validated['status']) {
            LeadGuard::settleOpenRequest($lead, $validated['status']);
        }

        return response()->json([
            'message' => __('db.Saved for :name.', ['name' => $lead->name]),
            'client' => $this->listPayload($lead->fresh(['assignedTo', 'nikahProfile.user'])),
        ]);
    }

    // Owner, 28 Dec 2026: "My reopen requests": what happened to each closed
    // lead the counselor asked to reopen (pending / approved / not approved
    // with the admin's note). Last 60 days.
    public function reopenRequests(Request $request): JsonResponse
    {
        $user = $request->user();
        $rows = \App\Support\LeadReopen::forCounselor($user);

        return response()->json([
            'requests' => $rows->map(fn ($r) => [
                'id' => $r->id,
                'lead_id' => $r->lead_id,
                'name' => $r->lead?->name,
                'phone_display' => $r->lead ? LeadGuard::maskPhone($r->lead->phone) : null,
                'state' => $r->state,
                'note' => $r->note,
                'review_note' => $r->review_note,
                'created_at' => $r->created_at?->toIso8601String(),
                'reviewed_at' => $r->reviewed_at?->toIso8601String(),
                // Approved and still mine: the client page opens.
                'can_open' => $r->state === 'approved' && $r->lead && (int) $r->lead->assigned_to === (int) $user->id,
            ])->values(),
            'pending_count' => $rows->where('state', 'pending')->count(),
        ]);
    }

    // Owner, 25 Dec 2026: the app reports every Call / WhatsApp tap, so the
    // office sees who contacted which client and when (LeadGuard::logContact).
    public function contactAction(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeClient($lead);
        $validated = $request->validate(['action' => ['required', 'in:'.implode(',', LeadGuard::CONTACT_ACTIONS)]]);

        LeadGuard::logContact($lead, $validated['action']);

        return response()->json(['client' => $this->listPayload($lead->fresh(['assignedTo', 'nikahProfile.user', 'latestCloseRequest']))]);
    }

    public function linkProfile(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeClient($lead);

        $validated = $request->validate(['nikah_profile_id' => ['required', 'exists:nikah_profiles,id']]);

        // Only the same person's profile, or one this counselor registered;
        // never a profile already on another client (LeadGuard).
        if ($refusal = LeadGuard::linkRefusal($lead, \App\Models\NikahProfile::findOrFail($validated['nikah_profile_id']))) {
            return response()->json(['message' => $refusal, 'errors' => ['nikah_profile_id' => [$refusal]]], 422);
        }

        $lead->update(['nikah_profile_id' => $validated['nikah_profile_id'], 'status' => \App\Models\Lead::statusForLinkedProfile((int) $validated['nikah_profile_id'])]);

        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'profile_linked', 'Sallaamti Nikah profile linked to this client.');

        return response()->json(['client' => $this->detailPayload($lead->fresh(['assignedTo', 'nikahProfile.user']))]);
    }

    public function addToShortlist(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeClient($lead);

        $validated = $request->validate([
            'nikah_profile_id' => ['required', 'exists:nikah_profiles,id'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($refusal = $this->candidateRefusal($lead, (int) $validated['nikah_profile_id'])) {
            return $refusal;
        }

        $item = LeadShortlistItem::firstOrCreate(
            ['lead_id' => $lead->id, 'nikah_profile_id' => $validated['nikah_profile_id']],
            ['note' => $validated['note'] ?? null, 'created_by' => auth()->id()]
        );

        if ($item->wasRecentlyCreated) {
            $candidate = NikahProfile::find($validated['nikah_profile_id']);
            MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'candidate_shortlisted', "Candidate {$candidate?->public_token} shortlisted.");
        }

        return response()->json(['message' => __('db.Added to shortlist.')], $item->wasRecentlyCreated ? 201 : 200);
    }

    public function removeFromShortlist(Lead $lead, LeadShortlistItem $item): JsonResponse
    {
        $this->authorizeClient($lead);
        abort_unless((int) $item->lead_id === (int) $lead->id, 404);

        $item->delete();

        return response()->json(['message' => __('db.Removed from shortlist.')]);
    }

    // "Mark Final" — the client liked this specific shortlisted candidate,
    // confirmed verbally/over WhatsApp/etc., so the counselor records that
    // here and the candidate moves straight into Proposals instead of a
    // separate manual add-to-batch step. MatchmakingConsent has no
    // candidate-level column (it's a lead-wide record), so the candidate
    // this finalize was about is only traceable via the proposal it
    // creates and the timeline event below — not by querying consents.
    public function finalizeShortlistItem(Request $request, Lead $lead, LeadShortlistItem $item): JsonResponse
    {
        $this->authorizeClient($lead);
        abort_unless((int) $item->lead_id === (int) $lead->id, 404);
        abort_unless($lead->nikah_profile_id, 422, 'This client needs a linked Nikah profile before a candidate can be finalized into a proposal.');

        $validated = $request->validate([
            // Optional since the counselor app dropped its Consent step
            // (28 Nov 2026) — older app builds still send it.
            'method' => ['nullable', 'in:' . implode(',', array_keys(MatchmakingConsent::METHODS))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $validated['method'] = $validated['method'] ?? 'other';

        $candidate = $item->nikahProfile;

        DB::transaction(function () use ($lead, $item, $validated, $candidate) {
            // createBatch()'s own precondition — only record it if this is
            // genuinely the first time, so finalizing several candidates
            // for the same client doesn't pile up redundant consent rows.
            if (!$lead->hasActiveConsent('matchmaking_participation')) {
                MatchmakingConsent::create([
                    'lead_id' => $lead->id,
                    'consent_type' => 'matchmaking_participation',
                    'method' => $validated['method'],
                    'notes' => $validated['notes'] ?? null,
                    'recorded_by' => auth()->id(),
                    'granted_at' => now(),
                ]);
                MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'consent_recorded', MatchmakingConsent::TYPES['matchmaking_participation'] . ' consent recorded (' . MatchmakingConsent::METHODS[$validated['method']] . ').');
            }

            $batch = ProposalBatch::where('lead_id', $lead->id)
                ->where('status', 'draft')
                ->withCount('proposals')
                ->get()
                ->first(fn ($b) => $b->proposals_count < 5);

            if (!$batch) {
                $batch = ProposalBatch::create([
                    'lead_id' => $lead->id,
                    'nikah_profile_id' => $lead->nikah_profile_id,
                    'matchmaker_id' => auth()->id(),
                    'batch_number' => ProposalBatch::where('lead_id', $lead->id)->max('batch_number') + 1,
                    'status' => 'draft',
                ]);
            }

            MatchProposal::firstOrCreate(
                ['proposal_batch_id' => $batch->id, 'candidate_profile_id' => $item->nikah_profile_id],
                ['internal_notes' => $validated['notes'] ?? null]
            );

            MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'candidate_finalized', 'Candidate ' . ($candidate?->public_token ?? '#' . $item->nikah_profile_id) . " finalized and moved to Proposal Batch #{$batch->batch_number}.");

            // A fresh checkpoint for the counselor to follow up — same
            // column the admin leads table already highlights once it's
            // due (see 39cbb0e), so this stage shows up there too.
            $lead->update(['next_follow_up_at' => now()->addDays(7)]);

            $item->delete();
        });

        return response()->json(['message' => __('db.Candidate finalized — moved to Proposals.')]);
    }

    public function saveRequirement(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeClient($lead);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['array'],
            'items.*.requirement_type' => ['required_with:items', 'string', 'max:100'],
            'items.*.requirement_value' => ['required_with:items', 'string', 'max:255'],
            'items.*.priority' => ['required_with:items', 'in:must_have,preferred,flexible'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $requirement = MatchmakingRequirement::firstOrCreate(
            ['lead_id' => $lead->id],
            ['created_by' => auth()->id()]
        );
        $requirement->update(['notes' => $validated['notes'] ?? null]);

        $requirement->items()->delete();
        foreach ($validated['items'] ?? [] as $item) {
            $requirement->items()->create($item);
        }

        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'requirements_saved', 'Matchmaking requirements ' . ($requirement->wasRecentlyCreated ? 'created' : 'updated') . '.', [
            'item_count' => count($validated['items'] ?? []),
        ]);

        return response()->json(['message' => __('db.Requirements saved.')]);
    }

    public function recordConsent(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeClient($lead);

        $validated = $request->validate([
            'consent_type' => ['required', 'in:' . implode(',', array_keys(MatchmakingConsent::TYPES))],
            'method' => ['required', 'in:' . implode(',', array_keys(MatchmakingConsent::METHODS))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $validated['lead_id'] = $lead->id;
        $validated['recorded_by'] = auth()->id();
        $validated['granted_at'] = now();

        MatchmakingConsent::create($validated);

        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'consent_recorded', MatchmakingConsent::TYPES[$validated['consent_type']] . ' consent recorded (' . MatchmakingConsent::METHODS[$validated['method']] . ').');

        return response()->json(['message' => __('db.Consent recorded.')], 201);
    }

    // The counselor-assisted counterpart to Api\V1\NikahHireCounselorController
    // ::submitPackage() — a client who registered themselves can pick a
    // package and submit payment proof from the member app, but until now
    // there was no equivalent for a counselor doing it on their behalf
    // (walk-in clients, or anyone the counselor is actively helping), even
    // though the admin side (Admin\LeadController::confirmPackagePayment())
    // has always been able to review and confirm one. Deliberately
    // "submitted, admin reviews" rather than assigning the package
    // immediately — keeps real money under the same admin oversight every
    // other payment path already goes through, and needs no new admin UI
    // since confirmPackagePayment()/rejectPackagePayment() already exist.
    public function submitPackagePayment(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeClient($lead);
        abort_if($lead->package_payment_status === 'submitted', 422, 'A package payment is already awaiting review for this client.');

        $validated = $request->validate([
            'nikah_package_id' => ['required', 'exists:nikah_packages,id'],
            'payment_method' => ['required', 'in:jazzcash,bank_transfer,easypaisa'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'payment_screenshot' => ['required', 'image', 'max:4096'],
        ]);

        $package = NikahPackage::active()->findOrFail($validated['nikah_package_id']);
        abort_if($package->isOneTime(), 422, 'That package is not a Nikah counseling package.');

        $screenshotPath = ImageOptimizer::store($request->file('payment_screenshot'), 'nikah/payments', 'private');

        $lead->update([
            'pending_package_id' => $package->id,
            'package_payment_method' => $validated['payment_method'],
            'package_payment_reference' => $validated['payment_reference'] ?? null,
            'package_payment_screenshot' => $screenshotPath,
            'package_payment_status' => 'submitted',
            'package_payment_rejection_reason' => null,
        ]);

        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'package_payment_submitted', auth()->user()->name . " selected the {$package->name} package for this client and submitted payment proof.");

        User::role('admin')->each(function ($admin) use ($lead) {
            try {
                $admin->notify(new NewPackagePaymentSubmitted($lead));
            } catch (\Throwable $e) {
                \Log::error('NewPackagePaymentSubmitted notification failed: ' . $e->getMessage());
            }
        });

        return response()->json(['client' => $this->detailPayload($lead->fresh(['assignedTo', 'nikahProfile.user']))]);
    }

    public function requestConsent(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeClient($lead);

        $validated = $request->validate([
            'consent_type' => ['required', 'in:' . implode(',', array_keys(MatchmakingConsent::TYPES))],
        ]);

        $alreadyPending = MatchmakingConsentRequest::where('lead_id', $lead->id)
            ->where('consent_type', $validated['consent_type'])
            ->where('status', 'pending')
            ->exists();

        if ($alreadyPending) {
            return response()->json(['message' => "Already waiting on {$lead->name} to confirm this."]);
        }

        $consentRequest = MatchmakingConsentRequest::create([
            'lead_id' => $lead->id,
            'consent_type' => $validated['consent_type'],
            'requested_by' => auth()->id(),
            'requested_at' => now(),
        ]);

        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'consent_requested', MatchmakingConsent::TYPES[$validated['consent_type']] . ' consent requested — waiting on the client to confirm.');

        if ($lead->nikahProfile?->user) {
            try {
                $lead->nikahProfile->user->notify(new \App\Notifications\NewConsentRequested($consentRequest));
            } catch (\Throwable $e) {
                \Log::error('NewConsentRequested notification failed: ' . $e->getMessage());
            }
        }

        return response()->json(['message' => "Consent request sent — {$lead->name} will be notified in the Sallaamti app."], 201);
    }

    public function revokeConsent(Lead $lead, MatchmakingConsent $consent): JsonResponse
    {
        $this->authorizeClient($lead);
        abort_unless((int) $consent->lead_id === (int) $lead->id, 404);
        abort_if(!$consent->isActive(), 422, 'This consent was already revoked.');

        $consent->update(['revoked_at' => now(), 'revoked_by' => auth()->id()]);

        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'consent_revoked', MatchmakingConsent::TYPES[$consent->consent_type] . ' consent revoked.');

        return response()->json(['message' => __('db.Consent revoked.')]);
    }

    // Walk-in/counselor-registered clients only ever get a random, never-
    // shown password (RegistersMinimalUsers::createMinimalUser()), so they
    // have no way to log into the member app themselves — the progress
    // link's own PIN setup is device-trust-bound, not a portable
    // credential. This lets the counselor set a real, known temporary
    // password and hand it to the client directly (in person, WhatsApp,
    // etc.); must_change_password then prompts the client to pick their
    // own on first login, with an option to dismiss and keep using it.
    public function setLoginPassword(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeClient($lead);

        $user = $lead->nikahProfile?->user;
        abort_unless($user, 422, 'This client needs a linked Sallaamti profile before a login password can be set.');

        $validated = $request->validate([
            'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::defaults()],
        ]);

        $user->update([
            'password' => \Illuminate\Support\Facades\Hash::make($validated['password']),
            'must_change_password' => true,
            'has_real_password' => true,
        ]);

        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'login_password_set', 'A temporary login password was set for this client by their Nikah Counselor.');

        return response()->json(['message' => __('db.Login password set — share it with the client now.')]);
    }

    public function createBatch(Lead $lead): JsonResponse
    {
        $this->authorizeClient($lead);
        abort_unless($lead->nikah_profile_id, 422, 'This client needs a linked Nikah profile before a proposal batch can be sent to them.');

        // Owner (28 Nov 2026): the counselor app no longer has a Consent
        // step — the client's agreement to take part is already obtained at
        // registration and on the customer-service verification call. The
        // consent row is still required (and still revocable by admin), so
        // it's recorded here automatically, the same way
        // finalizeShortlistItem() already does on Mark Final.
        if (!$lead->hasActiveConsent('matchmaking_participation')) {
            MatchmakingConsent::create([
                'lead_id' => $lead->id,
                'consent_type' => 'matchmaking_participation',
                'method' => 'other',
                'notes' => 'Recorded automatically when the counselor started a proposal batch (consent is confirmed at registration/verification).',
                'recorded_by' => auth()->id(),
                'granted_at' => now(),
            ]);
            MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'consent_recorded', MatchmakingConsent::TYPES['matchmaking_participation'] . ' consent recorded automatically (proposal batch started).');
        }

        $batchNumber = ProposalBatch::where('lead_id', $lead->id)->max('batch_number') + 1;

        $batch = ProposalBatch::create([
            'lead_id' => $lead->id,
            'nikah_profile_id' => $lead->nikah_profile_id,
            'matchmaker_id' => auth()->id(),
            'batch_number' => $batchNumber,
            'status' => 'draft',
        ]);

        return response()->json(['batch' => $this->batchPayload($batch)], 201);
    }

    public function addProposal(Request $request, Lead $lead, ProposalBatch $batch): JsonResponse
    {
        $this->authorizeClient($lead);
        abort_unless((int) $batch->lead_id === (int) $lead->id, 404);
        abort_unless($batch->status === 'draft', 422, 'Only a draft batch can have candidates added.');

        $validated = $request->validate([
            'candidate_profile_id' => ['required', 'exists:nikah_profiles,id'],
            'match_reasons' => ['nullable', 'array'],
            'match_reasons.*' => ['string', 'max:255'],
            'internal_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($refusal = $this->candidateRefusal($lead, (int) $validated['candidate_profile_id'])) {
            return $refusal;
        }

        if ($batch->proposals()->count() >= 5) {
            return response()->json(['message' => 'A proposal batch is capped at 5 curated candidates — create a new batch for more.'], 422);
        }

        MatchProposal::firstOrCreate(
            ['proposal_batch_id' => $batch->id, 'candidate_profile_id' => $validated['candidate_profile_id']],
            ['match_reasons' => $validated['match_reasons'] ?? null, 'internal_notes' => $validated['internal_notes'] ?? null]
        );

        return response()->json(['batch' => $this->batchPayload($batch->fresh('proposals.candidate.user'))], 201);
    }

    public function removeProposal(Lead $lead, ProposalBatch $batch, MatchProposal $proposal): JsonResponse
    {
        $this->authorizeClient($lead);
        abort_unless((int) $batch->lead_id === (int) $lead->id && (int) $proposal->proposal_batch_id === (int) $batch->id, 404);
        abort_unless($batch->status === 'draft', 422);

        $proposal->delete();

        return response()->json(['message' => __('db.Candidate removed from the batch.')]);
    }

    public function sendBatch(Lead $lead, ProposalBatch $batch): JsonResponse
    {
        $this->authorizeClient($lead);
        abort_unless((int) $batch->lead_id === (int) $lead->id, 404);

        // Sending again (double tap, stale screen) reset every answered
        // candidate back to "sent" and pushed the client a second time.
        // 'ready' = sent back by admin (ProposalBatchApprovalController::reject).
        if (!in_array($batch->status, ['draft', 'ready'], true)) {
            return response()->json(['message' => __('db.This batch was already sent.')], 422);
        }

        if ($batch->proposals()->count() === 0) {
            return response()->json(['message' => 'Add at least one candidate before sending.'], 422);
        }

        if ($lead->nikah_package_id && $lead->packageExpired()) {
            return response()->json(['message' => "This client's {$lead->nikahPackage->name} package expired on {$lead->package_expires_at->format('d M Y')} — renew it before sending more proposals."], 422);
        }

        $remaining = $lead->remainingProposalAllowance();
        if ($remaining !== null && $batch->proposals()->count() > $remaining) {
            $word = $remaining === 1 ? 'proposal' : 'proposals';
            return response()->json(['message' => "This client's {$lead->nikahPackage->name} package only has {$remaining} {$word} remaining, but this batch has {$batch->proposals()->count()}."], 422);
        }

        // Trainee-access addendum (15/16 Nov 2026) — a Probation counselor's
        // "Send" doesn't reach the client directly; it waits for an admin/
        // senior to approve it first (Admin\ProposalBatchApprovalController).
        // A certified matchmaker (or an admin acting as one) always sends
        // straight through, same as before this addendum.
        if (auth()->user()->hasRole('matchmaker_trainee') && !auth()->user()->hasRole('matchmaker')) {
            $batch->update(['status' => 'pending_approval']);

            MatchmakingTimelineEvent::log($lead, $batch->nikahProfile, 'proposal_batch_pending_approval', "Proposal Batch #{$batch->batch_number} sent for admin approval ({$batch->proposals()->count()} candidates).");

            User::role('admin')->each(function ($admin) use ($batch) {
                try {
                    $admin->notify(new ProposalBatchAwaitingApproval($batch));
                } catch (\Throwable $e) {
                    \Log::error('ProposalBatchAwaitingApproval notification failed: ' . $e->getMessage());
                }
            });

            return response()->json(['batch' => $this->batchPayload($batch->fresh('proposals.candidate.user'))]);
        }

        app(ProposalBatchDispatcher::class)->dispatch($batch);

        return response()->json(['batch' => $this->batchPayload($batch->fresh('proposals.candidate.user'))]);
    }

    private function listPayload(Lead $lead): array
    {
        return [
            'id' => $lead->id,
            'name' => $lead->name,
            'gender' => $lead->gender,
            'phone' => $lead->phone,
            // Shown on screen; plain counselors see it masked and contact through Call / WhatsApp (logged).
            'phone_display' => LeadGuard::phoneForViewer($lead),
            'email' => $lead->email,
            'status' => $lead->status,
            // New for more than 24 hours, nobody has called (29 Dec 2026).
            'is_late' => $lead->isLate(),
            'source' => $lead->source,
            'assigned_to' => $lead->assignedTo ? ['id' => $lead->assignedTo->id, 'name' => $lead->assignedTo->name] : null,
            'is_converted' => $lead->isConverted(),
            // Same "Profile #" the admin panel shows (NikahProfile::id) —
            // null until this lead is linked to a registered profile.
            'nikah_profile_id' => $lead->nikah_profile_id,
            // not_registered / pending / rejected / verified — drives the
            // app's coloured status marker (see App\Support\NcClientState).
            'verification_state' => NcClientState::verificationState($lead),
            'is_own_client' => NcClientState::isOwnClient($lead),
            'next_follow_up_at' => $lead->next_follow_up_at?->toDateString(),
            // overdue / today / upcoming / null (done or no date)
            'follow_up_urgency' => $lead->followUpUrgency(),
            'follow_up_count' => (int) $lead->follow_up_count,
            // Null once the lead has moved forward (account / payment / verified): no limit then.
            'follow_up_limit' => in_array($lead->status, LeadGuard::PROGRESS_STATUSES, true) ? null : LeadGuard::MAX_FOLLOW_UPS,
            'days_late' => $lead->followUpUrgency() === 'overdue' ? (int) $lead->next_follow_up_at->startOfDay()->diffInDays(now()->startOfDay()) : 0,
            'created_at' => $lead->created_at->toIso8601String(),
            // 25 Dec 2026: an open (or recently decided) close request, else null.
            'close_request' => $lead->visibleCloseRequest()?->apiPayload(),
            'unread_message_count' => array_key_exists('unread_message_count', $lead->getAttributes())
                ? (int) $lead->unread_message_count
                : $lead->clientMessages()->where('sender_id', '!=', auth()->id())->where('is_read', false)->count(),
            // 29 Dec 2026: the same facts as the admin's lead list.
            'facts' => $lead->factsPayload(),
        ];
    }

    private function detailPayload(Lead $lead): array
    {
        return [
            'id' => $lead->id,
            'name' => $lead->name,
            'gender' => $lead->gender,
            'phone' => $lead->phone,
            // Shown on screen; plain counselors see it masked and contact through Call / WhatsApp (logged).
            'phone_display' => LeadGuard::phoneForViewer($lead),
            'email' => $lead->email,
            'looking_for' => $lead->looking_for,
            'status' => $lead->status,
            // New for more than 24 hours, nobody has called (29 Dec 2026).
            'is_late' => $lead->isLate(),
            'source' => $lead->source,
            'notes' => $lead->notes,
            'next_follow_up_at' => $lead->next_follow_up_at?->toDateString(),
            'follow_up_urgency' => $lead->followUpUrgency(),
            'follow_up_count' => (int) $lead->follow_up_count,
            // Null once the lead has moved forward (account / payment / verified): no limit then.
            'follow_up_limit' => in_array($lead->status, LeadGuard::PROGRESS_STATUSES, true) ? null : LeadGuard::MAX_FOLLOW_UPS,
            'assigned_to' => $lead->assignedTo ? ['id' => $lead->assignedTo->id, 'name' => $lead->assignedTo->name] : null,
            'is_converted' => $lead->isConverted(),
            'nikah_profile_id' => $lead->nikah_profile_id,
            // Owner (2 Dec 2026): the counselor sends the client's profile to
            // the other family on WhatsApp, with the profile number. No name,
            // phone or photo, only what a match family needs to decide.
            'share_text' => $lead->nikahProfile ? self::shareText($lead->nikahProfile, auth()->user()) : null,
            'verification_state' => NcClientState::verificationState($lead),
            'is_own_client' => NcClientState::isOwnClient($lead),
            // 25 Dec 2026: name/phone/email/source the app must show read-only
            // (already filled, and this user may not change them).
            'close_request' => $lead->visibleCloseRequest()?->apiPayload(),
            // 29 Dec 2026: the same facts as the admin's lead page.
            'facts' => $lead->factsPayload(),
            'interest' => $lead->interest,
            'locked_fields' => LeadIdentityLock::locksFor($lead)
                ? array_values(array_filter(LeadIdentityLock::FIELDS, fn ($f) => filled($lead->{$f})))
                : [],
            // Answers "is this client even reachable in-app, or is
            // everything happening over WhatsApp?" — null means no member
            // account exists yet (no Nikah profile registered), so there's
            // nothing to check; otherwise the most recent device-token
            // last_seen_at (refreshed on every member-app login/session-
            // restore — see SallaamtiFlutterApp's registerThisDevice())
            // doubles as "last time they had the app open."
            // 2 Dec 2026: a client who never allowed notifications has no
            // device token, so they showed as never active. Also count their
            // app sign-in token's last use (Sanctum updates it on every request).
            'member_app_last_seen_at' => $lead->nikahProfile?->user ? self::memberLastSeen($lead->nikahProfile->user->id) : null,
            'member_has_account' => (bool) $lead->nikahProfile?->user,
            // The one-time verification fee on the profile itself —
            // distinct from the package fields right below. A counselor-
            // registered profile is deliberately exempt from the 7-day
            // self-service payment deadline (see NikahProfile::
            // startsPaymentDeadline()), so this can sit at 'unpaid'
            // indefinitely — a client who agrees to pay only once contact
            // sharing is actually about to happen needs the walk-in
            // wizard's payment step to be skippable, and a way back to it
            // later, not a forced payment at registration time.
            'profile_payment_status' => $lead->nikahProfile?->payment_status,
            'profile_payment_amount' => $lead->nikahProfile?->payment_amount,
            'profile_payment_rejection_reason' => $lead->nikahProfile?->payment_rejection_reason,
            // What customer service should collect (CSR fee upload, 20 Dec 2026).
            'profile_verification_fee' => $lead->nikahProfile?->applicableVerificationFee(),
            'nikah_package_id' => $lead->nikah_package_id,
            'package_name' => $lead->nikahPackage?->name,
            'package_expires_at' => $lead->package_expires_at?->toDateString(),
            // The screen that selects/submits a package for this client — see
            // Matchmaker\ClientController::submitPackagePayment() — needs
            // these to show "awaiting review" / a rejection reason instead
            // of silently repeating the same form with no explanation.
            'package_payment_status' => $lead->package_payment_status,
            'package_payment_rejection_reason' => $lead->package_payment_rejection_reason,
            'remaining_proposal_allowance' => $lead->remainingProposalAllowance(),
            'created_at' => $lead->created_at->toIso8601String(),
            'unread_message_count' => $lead->clientMessages()->where('sender_id', '!=', auth()->id())->where('is_read', false)->count(),
            'shortlist' => $lead->relationLoaded('shortlistItems') ? $lead->shortlistItems->map(fn ($item) => [
                'id' => $item->id,
                'note' => $item->note,
                'created_by' => $item->createdBy?->name,
                'candidate' => $item->nikahProfile ? [
                    'id' => $item->nikahProfile->id,
                    'age' => $item->nikahProfile->age,
                    'city' => $item->nikahProfile->city,
                    'sect' => $item->nikahProfile->sect,
                    // Added for the Shortlist tab's "Share on WhatsApp"
                    // button — same matchmaker-visible, non-identity fields
                    // NikahBrowseController's own cardPayload() already
                    // exposes, just also here so the share text has more
                    // than age/city/sect to go on.
                    'marital_status' => $item->nikahProfile->marital_status,
                    'height' => $item->nikahProfile->height,
                    'education' => $item->nikahProfile->education,
                    'profession' => $item->nikahProfile->profession,
                ] : null,
                'match_score' => $item->nikahProfile ? $lead->matchScoreWith($item->nikahProfile) : null,
            ]) : null,
            'requirement' => $lead->relationLoaded('requirement') && $lead->requirement ? [
                'notes' => $lead->requirement->notes,
                'items' => $lead->requirement->items->map(fn ($item) => [
                    'requirement_type' => $item->requirement_type,
                    'requirement_value' => $item->requirement_value,
                    'priority' => $item->priority,
                    'notes' => $item->notes,
                ]),
            ] : null,
            'consents' => $lead->relationLoaded('consents') ? $lead->consents->map(fn ($c) => [
                'id' => $c->id,
                'consent_type' => $c->consent_type,
                'label' => MatchmakingConsent::TYPES[$c->consent_type] ?? $c->consent_type,
                'method' => $c->method,
                'is_active' => $c->isActive(),
                'granted_at' => $c->granted_at?->toIso8601String(),
                'revoked_at' => $c->revoked_at?->toIso8601String(),
                'recorded_by' => $c->recordedBy?->name,
            ]) : null,
            'consent_requests' => $lead->relationLoaded('consentRequests') ? $lead->consentRequests->map(fn ($r) => [
                'id' => $r->id,
                'consent_type' => $r->consent_type,
                'label' => MatchmakingConsent::TYPES[$r->consent_type] ?? $r->consent_type,
                'status' => $r->status,
                'requested_at' => $r->requested_at?->toIso8601String(),
            ]) : null,
            'proposal_batches' => $lead->relationLoaded('proposalBatches') ? $lead->proposalBatches->map(fn ($b) => $this->batchPayload($b)) : null,
            'timeline' => $lead->relationLoaded('timelineEvents') ? $lead->timelineEvents->map(fn ($e) => [
                'id' => $e->id,
                'event_type' => $e->event_type,
                'description' => $e->description,
                'matchmaker' => $e->matchmaker?->name,
                'created_at' => $e->created_at->toIso8601String(),
            ]) : null,
        ];
    }

    private function batchPayload(ProposalBatch $batch): array
    {
        return [
            'id' => $batch->id,
            'batch_number' => $batch->batch_number,
            'status' => $batch->status,
            'sent_at' => $batch->sent_at?->toIso8601String(),
            'proposals' => $batch->relationLoaded('proposals') ? $batch->proposals->map(fn ($p) => [
                'id' => $p->id,
                'status' => $p->status,
                'response' => $p->response,
                'candidate' => $p->candidate ? [
                    'id' => $p->candidate->id,
                    'age' => $p->candidate->age,
                    'city' => $p->candidate->city,
                    'sect' => $p->candidate->sect,
                ] : null,
            ]) : null,
        ];
    }

    // Plain lines (no symbols), in the counselor app's language.
    public static function shareText(\App\Models\NikahProfile $p, ?\App\Models\User $counselor): string
    {
        $ur = app()->getLocale() === 'ur';
        $gender = $p->user?->gender;
        $marital = [
            'never_married' => ['Never married', 'غیر شادی شدہ'],
            'divorced' => ['Divorced', 'طلاق یافتہ'],
            'khula' => ['Khula', 'خلع یافتہ'],
            'widowed' => ['Widowed', 'بیوہ / رنڈوا'],
            'separated' => ['Separated', 'علیحدگی'],
            'married' => ['Married', 'شادی شدہ'],
        ][$p->marital_status] ?? null;
        $who = $gender === 'female' ? ['Girl', 'لڑکی'] : ($gender === 'male' ? ['Boy', 'لڑکا'] : ['Profile', 'پروفائل']);
        $i = $ur ? 1 : 0;

        $lines = [
            ($ur ? 'سلامتی نکاح پروفائل #' : 'Sallaamti Nikah Profile #') . $p->id,
            implode(', ', array_filter([
                $who[$i],
                $p->age ? ($ur ? 'عمر ' . $p->age . ' سال' : $p->age . ' years') : null,
                $p->city,
            ])),
            $marital ? ($ur ? 'ازدواجی حیثیت: ' : 'Marital status: ') . $marital[$i] : null,
            $p->height ? ($ur ? 'قد: ' : 'Height: ') . $p->height : null,
            $p->education ? ($ur ? 'تعلیم: ' : 'Education: ') . $p->education : null,
            $p->profession ? ($ur ? 'پیشہ: ' : 'Profession: ') . $p->profession : null,
            $p->sect ? ($ur ? 'مسلک: ' : 'Sect: ') . $p->sect : null,
            $p->family_type ? ($ur ? 'خاندان: ' : 'Family: ') . $p->family_type : null,
            $p->verification_status === 'verified' ? ($ur ? 'تصدیق شدہ پروفائل' : 'Verified profile') : null,
            $p->about ? ($ur ? 'تعارف: ' : 'About: ') . \Illuminate\Support\Str::limit(strip_tags($p->about), 300) : null,
            '',
            $counselor
                ? ($ur ? 'مزید تفصیل اور رشتے کے لیے رابطہ: ' : 'For details and the proposal, contact: ') . $counselor->name . ($counselor->phone ? ', ' . $counselor->phone : '') . ($ur ? ' (نکاح کونسلر، سلامتی)' : ' (Nikah Counselor, Sallaamti)')
                : null,
            'www.sallaamti.com',
        ];

        return implode("\n", array_filter($lines, fn ($l) => $l !== null));
    }

    private static function memberLastSeen(int $userId): ?string
    {
        $times = array_filter([
            DeviceToken::where('user_id', $userId)->where('app', 'sallaamti_app')->max('last_seen_at'),
            \Illuminate\Support\Facades\DB::table('personal_access_tokens')
                ->where('tokenable_type', \App\Models\User::class)->where('tokenable_id', $userId)->max('last_used_at'),
        ]);
        if (!$times) {
            return null;
        }

        $latest = max(array_map(fn ($t) => \Illuminate\Support\Carbon::parse($t)->getTimestamp(), $times));

        return \Illuminate\Support\Carbon::createFromTimestamp($latest)->toIso8601String();
    }
}
