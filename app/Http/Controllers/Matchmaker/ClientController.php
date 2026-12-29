<?php

namespace App\Http\Controllers\Matchmaker;

use App\Http\Controllers\Concerns\HasWizardSteps;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadShortlistItem;
use App\Models\MatchmakingConsent;
use App\Models\MatchmakingConsentRequest;
use App\Models\MatchmakingRequirement;
use App\Models\MatchmakingTimelineEvent;
use App\Models\MatchProposal;
use App\Models\NikahProfile;
use App\Models\ProposalBatch;
use App\Models\User;
use App\Services\Matchmaking\CompatibilityScorer;
use App\Services\Matchmaking\ProposalBatchDispatcher;
use App\Support\ClientCandidatePool;
use App\Support\LeadGuard;
use App\Support\NcClientState;
use Illuminate\Http\Request;

// The matchmaker's own themed workspace — separate routes/views from
// Admin\LeadController (which stays exactly as-is for admin's global
// oversight), but built on the exact same Lead/LeadShortlistItem models,
// never a parallel data store (spec doc §52). Scoped to the current
// matchmaker's own assigned leads unless they're also a full admin.
class ClientController extends Controller
{
    use HasWizardSteps;

    protected string $wizardKey = 'admin_nikah_profile';

    // Full admins already bypass the assigned_to scoping; leads.manage grants
    // the same cross-matchmaker visibility without the rest of the admin
    // role — the "Senior Matchmaker" ability, assignable via the normal
    // admin > Users > Roles permission grid (App\Support\PermissionCatalog).
    private function canManageTeam(): bool
    {
        return auth()->user()->hasRole('admin') || auth()->user()->can('leads.manage');
    }

    private function baseQuery()
    {
        $query = Lead::with(['assignedTo', 'nikahProfile.user']);

        if (!$this->canManageTeam()) {
            $query->where('assigned_to', auth()->id());
        }

        return $query;
    }

    // Owner, 29 Dec 2026: the counselor / CR list works like Admin > Leads
    // (same cards, chips, filters and columns), on their own clients only.
    // $except leaves some filters out, so each card row counts within the rest.
    private function filteredClients(Request $request, array $except = [])
    {
        $query = $this->baseQuery();
        $on = fn (string $key) => ! in_array($key, $except, true);

        $statuses = $this->pickedStatuses($request);
        if ($on('status') && $statuses) {
            Lead::applyStatusFilter($query, $statuses); // 'late' = New for more than 24 hours
        }
        // The "Calls Due Today" card links here: same rule as its count.
        if ($on('due') && $request->boolean('due')) {
            $query->whereDate('next_follow_up_at', '<=', now())->whereNotIn('status', Lead::NO_FOLLOW_UP_STATUSES);
        }
        if ($on('status') && $request->boolean('registered')) {
            $query->whereIn('status', Lead::REGISTERED_STATUSES);
        }
        if ($request->boolean('active_batches')) {
            $query->whereHas('proposalBatches', fn ($q) => $q->whereIn('status', ['sent', 'partially_responded']));
        }
        if ($this->canManageTeam() && $request->filled('assigned_to')) {
            $request->assigned_to === 'none' ? $query->whereNull('assigned_to') : $query->where('assigned_to', $request->assigned_to);
        }
        if ($on('interest') && $request->filled('interest') && array_key_exists($request->interest, Lead::INTERESTS)) {
            $request->interest === 'nikah'
                ? $query->where(fn ($q) => $q->where('interest', 'nikah')->orWhereNull('interest'))
                : $query->where('interest', $request->interest);
        }
        if ($request->filled('city')) {
            $query->where('city', $request->city);
        }
        // Owner, 28 Dec 2026: "Aaj mili" / "Aaj badli" (Pakistan day).
        if (in_array($request->input('today'), ['assigned', 'changed'], true)) {
            $query->whereBetween($request->input('today') === 'assigned' ? 'assigned_at' : 'status_changed_at', \App\Support\NcWork::dayBounds(\App\Support\NcWork::today()));
        }
        $metricFilter = \App\Support\NcStats::applyMetric($query, auth()->user(), $request->input('metric'), $request->input('range'), $request->input('from'), $request->input('to'));
        // Smart search (29 Dec 2026): any way of typing the number, # numbers, name/email/city.
        \App\Support\LeadSearch::apply($query, $request->input('search'));

        return [$query, $metricFilter];
    }

    // ?status=new (old links, the app) or ?status[]=new&status[]=contacted (the form).
    private function pickedStatuses(Request $request): array
    {
        return array_values(array_intersect((array) $request->input('status', []), Lead::filterKeys()));
    }

    public function index(Request $request)
    {
        $canManageTeam = $this->canManageTeam();

        [$query, $metricFilter] = $this->filteredClients($request);

        // Default: most urgent call first (Lead::scopeOrderByFollowUpPriority).
        $sort = in_array($request->input('sort'), ['newest', 'follow_up'], true) ? $request->input('sort') : 'priority';
        match ($sort) {
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'follow_up' => $query->orderByRaw('next_follow_up_at IS NULL')->orderBy('next_follow_up_at'),
            default => $query->orderByFollowUpPriority(),
        };

        // The same facts as the admin's lead list (owner, 29 Dec 2026; <x-lead-facts>).
        $clients = $query->with(['requirement.items', 'shortlistItems', 'proposalBatches', 'nikahPackage', 'latestCloseRequest', 'createdBy:id,name'])
            ->withExists('requirement')
            ->withCount('shortlistItems')
            ->withExists(['consents as has_participation_consent' => fn ($q) => $q->active()->where('consent_type', 'matchmaking_participation')])
            ->withExists(['proposalBatches as has_sent_batch' => fn ($q) => $q->where('status', 'sent')])
            ->withExists(['proposalBatches as has_matched_proposal' => fn ($q) => $q->whereHas('proposals', fn ($pq) => $pq->where('response', 'interested'))])
            ->paginate(20)->withQueryString();

        $statuses = $this->pickedStatuses($request);
        // 29 Dec 2026 (504s on /matchmaker/clients): the counts below are kept per
        // counselor and filters until any lead or profile changes (AdminBadges
        // version), 60 s at most.
        $countsKey = 'nc.clients.counts.' . auth()->id() . '.' . md5(json_encode(collect($request->query())->except(['page', 'sort'])->sortKeys()->all()));
        [$stats, $interestCounts, $cities] = \App\Support\AdminBadges::remember($countsKey, 60, function () use ($request) {
            // Status cards / chips count within the other filters (like the admin's).
            [$base] = $this->filteredClients($request, ['status', 'due']);
            $base->reorder();
            $mine = $this->baseQuery();
            $stats = [
                'registered' => (clone $base)->whereIn('status', Lead::REGISTERED_STATUSES)->count(),
                'follow_ups_due' => (clone $base)->whereDate('next_follow_up_at', '<=', now())->whereNotIn('status', Lead::NO_FOLLOW_UP_STATUSES)->count(),
                'payment_due' => (clone $base)->where('package_payment_status', 'submitted')->count(),
            ];
            $stats['by_status'] = collect(Lead::splitLateCount((clone $base)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all(), $base));
            $stats['all'] = (int) $stats['by_status']->sum();
            [$interestBase] = $this->filteredClients($request, ['interest']);
            $interestCounts = $interestBase->reorder()->selectRaw("COALESCE(interest, 'nikah') as i, COUNT(*) as n")->groupBy('i')->pluck('n', 'i')->map(fn ($n) => (int) $n)->all();
            $cities = (clone $mine)->reorder()->whereNotNull('city')->where('city', '!=', '')
                ->selectRaw('city, COUNT(*) as total')->groupBy('city')->orderByRaw('LOWER(TRIM(city))')->get()
                ->map(fn ($c) => (object) ['city' => $c->city, 'total' => (int) $c->total]);

            return [$stats, $interestCounts, $cities];
        });

        // Found live (16 Nov 2026) — same gap as the admin side: a
        // Training/Assessed/Probation counselor (matchmaker_trainee) was
        // invisible to a senior counselor reassigning within their team.
        $matchmakers = $canManageTeam ? User::role(['admin', 'matchmaker', 'matchmaker_trainee'])->orderBy('name')->get() : collect();

        return view('matchmaker.clients.index', compact('clients', 'stats', 'canManageTeam', 'matchmakers', 'sort', 'metricFilter', 'statuses', 'interestCounts', 'cities'));
    }

    public function create()
    {
        $canManageTeam = $this->canManageTeam();

        // Found live (16 Nov 2026) — same gap as the admin side: a
        // Training/Assessed/Probation counselor (matchmaker_trainee) was
        // invisible to a senior counselor reassigning within their team.
        $matchmakers = $canManageTeam ? User::role(['admin', 'matchmaker', 'matchmaker_trainee'])->orderBy('name')->get() : collect();

        // Owner, 29 Dec 2026: "New Nikah Profile" in the menu = this form
        // (step 1: the client), then straight into the profile wizard.
        $forProfile = request()->boolean('profile');

        return view('matchmaker.clients.create', compact('canManageTeam', 'matchmakers', 'forProfile'));
    }

    public function store(Request $request)
    {
        $canManageTeam = $this->canManageTeam();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['nullable', 'in:male,female'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            // Same as the admin lead form: new-profile match alerts and
            // city-wise assignment both go by the lead's city.
            'city' => ['nullable', 'string', 'max:80'],
            'looking_for' => ['nullable', 'in:self,family_member'],
            'source' => ['required', 'in:facebook,instagram,whatsapp,website,phone,referral,manual,other'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'next_follow_up_at' => ['nullable', 'date'],
            'assigned_to' => [$canManageTeam ? 'nullable' : 'prohibited', 'exists:users,id'],
        ]);

        $thenProfile = $request->boolean('then_profile');

        // Same client again with the number written another way (LeadGuard).
        // Owner, 29 Dec 2026: one lead per person, for everyone (phone / email).
        if ($existing = \App\Support\LeadDuplicates::find($validated['phone'] ?? null, $validated['email'] ?? null)) {
            // "New Nikah Profile" for a client already on my list: go on with
            // that lead instead of refusing (its profile, or the wizard).
            if ($thenProfile && (int) $existing->assigned_to === (int) auth()->id()) {
                return $existing->isConverted()
                    ? redirect()->route('matchmaker.clients.show', $existing)->with('status', __('db.This client is already on your list and has a profile.'))
                    : $this->convert($existing);
            }
            // A closed lead whose client got back in touch (owner, 27 Dec 2026).
            $result = \App\Support\LeadReopen::handle($existing, auth()->user(), $validated);
            if ($result['action'] === 'reopened') {
                return redirect()->route('matchmaker.clients.show', $result['lead'])->with('status', \App\Support\LeadReopen::reopenedMessage());
            }
            $message = $result['action'] === 'requested'
                ? \App\Support\LeadReopen::requestedMessage($existing)
                : \App\Support\LeadDuplicates::message($existing);
            // The lead that has it, with a link (owner, 29 Dec 2026).
            session()->flash('duplicate_lead', \App\Support\LeadDuplicates::reference($existing));

            return back()->withInput()->withErrors([\App\Support\LeadDuplicates::field($existing, $validated['phone'] ?? null) => $message])
                ->with('reopen_requested', $result['action'] === 'requested');
        }

        $validated['city'] = Lead::normalizeCity($validated['city'] ?? null);
        $validated['created_by'] = auth()->id();
        // A regular matchmaker can never assign a client to someone else,
        // even by tampering with the request — 'prohibited' above already
        // rejects the field outright for them, this is the value fallback.
        $validated['assigned_to'] = ($canManageTeam && !empty($validated['assigned_to'])) ? $validated['assigned_to'] : auth()->id();

        $lead = Lead::create($validated);

        MatchmakingTimelineEvent::log($lead, null, 'lead_received', "Lead received from {$lead->source}.");

        if ($thenProfile) {
            return $this->convert($lead);
        }

        return redirect()->route('matchmaker.clients.show', $lead)->with('status', 'Client added.');
    }

    public function show(Lead $lead)
    {
        $this->authorizeClient($lead);
        \App\Models\NcActivityEvent::leadOpened(auth()->user(), $lead->id);

        $lead->load([
            'assignedTo', 'nikahProfile.user', 'createdBy:id,name',
            'shortlistItems.nikahProfile.user', 'shortlistItems.createdBy',
            'requirement.items',
            'proposalBatches.proposals.candidate.user',
            'proposalBatches.proposals.nikahInterest',
            'timelineEvents.matchmaker', 'latestCloseRequest',
            'consents.recordedBy', 'consents.revokedBy',
            'consentRequests',
        ]);

        $canManageTeam = $this->canManageTeam();

        // Owner, 24 Dec 2026: the free profile search is for team managers
        // only. A plain counselor sees just the candidates that fit this
        // client's requirements (App\Support\ClientCandidatePool).
        $searchResults = collect();
        if ($canManageTeam && (request()->filled('search_city') || request()->filled('search_gender') || request()->filled('search_sect'))) {
            $query = NikahProfile::with('user')
                ->matchmakerVisible()
                ->whereNotIn('id', $lead->shortlistItems->pluck('nikah_profile_id'));

            if (request()->filled('search_gender')) {
                $query->whereHas('user', fn ($q) => $q->where('gender', request('search_gender')));
            }
            if (request()->filled('search_city')) {
                $query->where('city', 'like', '%' . request('search_city') . '%');
            }
            if (request()->filled('search_sect')) {
                $query->where('sect', 'like', '%' . request('search_sect') . '%');
            }

            $searchResults = $query->orderByDesc('created_at')->limit(20)->get();
        }

        $suggestions = collect();
        $poolBlock = null;
        if (!$canManageTeam) {
            $poolBlock = ClientCandidatePool::blockReason($lead);
            $shortlisted = $lead->shortlistItems->pluck('nikah_profile_id')->all();
            $suggestions = ClientCandidatePool::ranked($lead)
                ->reject(fn ($row) => in_array($row['profile']->id, $shortlisted))
                ->take(30)
                ->values();
        } elseif ($lead->requirement && $lead->requirement->items->isNotEmpty()) {
            $targetGender = $lead->gender === 'male' ? 'female' : ($lead->gender === 'female' ? 'male' : null);

            if ($targetGender) {
                $pool = NikahProfile::with('user')
                    ->matchmakerVisible()
                    ->whereHas('user', fn ($q) => $q->where('gender', $targetGender))
                    ->whereNotIn('id', $lead->shortlistItems->pluck('nikah_profile_id'))
                    ->latest('created_at')
                    ->limit(200) // bound the scoring pool; not a full-catalog scan
                    ->get();

                $suggestions = app(CompatibilityScorer::class)->rank($lead->requirement, $pool)->take(10);
            }
        }

        $canManageTeam = $this->canManageTeam();
        // Found live (16 Nov 2026) — same gap as the admin side: a
        // Training/Assessed/Probation counselor (matchmaker_trainee) was
        // invisible to a senior counselor reassigning within their team.
        $matchmakers = $canManageTeam ? User::role(['admin', 'matchmaker', 'matchmaker_trainee'])->orderBy('name')->get() : collect();
        $lockedToCreator = $this->isLockedToCreator($lead);
        $formStatuses = $this->statusesForForm($lead);

        // Profiles with this client's phone/email that no other lead holds: one-tap Link (owner, 26 Dec 2026)
        $profileSuggestions = rescue(fn () => \App\Support\ProfileSuggestions::forLead($lead)->whereNull('linked_lead_id')->values(), collect(), false);

        return view('matchmaker.clients.show', compact('lead', 'searchResults', 'suggestions', 'poolBlock', 'canManageTeam', 'matchmakers', 'lockedToCreator', 'formStatuses', 'profileSuggestions'));
    }

    public function update(Request $request, Lead $lead)
    {
        \App\Models\Lead::mapRetiredStatus($request);
        $this->authorizeClient($lead);
        LeadGuard::checkProfileStatus($lead, $request->input('status'));
        $canManageTeam = $this->canManageTeam();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['nullable', 'in:male,female'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'looking_for' => ['nullable', 'in:self,family_member'],
            'source' => ['required', 'in:facebook,instagram,whatsapp,website,phone,referral,manual,other'],
            // Same rule as the NC app (Api\V1\Matchmaker\ClientController):
            // customer service verifies, a counselor can't pick "Verified"
            // by hand. A lead that is already Verified may keep it.
            'status' => ['required', 'in:' . implode(',', $this->statusesForForm($lead))],
            'notes' => ['nullable', 'string', 'max:2000'],
            // Owner, 22 Dec 2026: a "Follow-up" lead must say when to call next
            // ('contacted' is the key of the status shown as "Follow-up").
            'next_follow_up_at' => ['nullable', 'date', 'required_if:status,contacted', ...LeadGuard::followUpRule($lead)],
            'close_reason' => ['nullable', 'string', 'max:1000'],
            'assigned_to' => [$canManageTeam ? 'nullable' : 'prohibited', 'exists:users,id'],
        ], [
            'next_follow_up_at.required_if' => __('db.Status is Follow-up: pick the date of the next call.'),
            'next_follow_up_at.before_or_equal' => LeadGuard::followUpMessage(),
        ]);
        unset($validated['close_reason']);

        // A counselor's close goes to the admin for approval (LeadGuard);
        // the lead keeps its status until then, the rest of the form saves.
        $closeRequested = false;
        if ($validated['status'] !== $lead->status && LeadGuard::isClosing($validated['status']) && !LeadGuard::trusted($lead)) {
            $reason = trim((string) $request->input('close_reason'));
            if (mb_strlen($reason) < 10) {
                throw LeadGuard::reasonError();
            }
            LeadGuard::requestClose($lead, $validated['status'], $reason);
            $validated['status'] = $lead->status;
            unset($validated['next_follow_up_at']);
            $closeRequested = true;
        }

        if (!$canManageTeam || empty($validated['assigned_to'])) {
            unset($validated['assigned_to']);
        }

        // Blank phone means "leave it as-is", same as the NC app: the
        // client's progress link is checked against this number, so
        // clearing it would lock them out of their own link.
        if (!$request->filled('phone')) {
            unset($validated['phone']);
        }

        $validated['city'] = Lead::normalizeCity($validated['city'] ?? null);

        // Name, phone, email and source: a plain counselor can only fill an
        // empty one (App\Support\LeadIdentityLock); every change is logged.
        [$validated, $identityChanges] = \App\Support\LeadIdentityLock::apply($lead, $validated);
        \App\Support\LeadDuplicates::guardUpdate($lead, $validated);

        if (!empty($validated['next_follow_up_at']) && $validated['next_follow_up_at'] !== $lead->next_follow_up_at?->toDateString()) {
            LeadGuard::countFollowUp($lead, $validated['status'] ?? null);
        }

        // Same lock as Admin\LeadController: a plain counselor's own lead
        // stays theirs, even for a Senior Matchmaker (leads.manage) editing
        // it from this team-wide view.
        $lockedToCreator = $this->isLockedToCreator($lead);
        $attemptedReassign = $lockedToCreator
            && isset($validated['assigned_to'])
            && (string) $validated['assigned_to'] !== (string) $lead->created_by;

        if ($lockedToCreator) {
            $validated['assigned_to'] = $lead->created_by;
        }

        $reassigned = !$lockedToCreator && isset($validated['assigned_to']) && $validated['assigned_to'] != $lead->assigned_to;
        $statusChanged = $lead->status !== $validated['status'];
        $lead->update($validated);
        \App\Support\LeadIdentityLock::log($lead, $identityChanges);

        if ($reassigned) {
            MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'reassigned', 'Client reassigned to ' . ($lead->assignedTo?->name ?? 'a different Nikah Counselor') . '.');

            if ($lead->assignedTo) {
                try {
                    $lead->assignedTo->notify(new \App\Notifications\MatchmakerLeadAssigned($lead));
                } catch (\Throwable $e) {
                    \Log::error('MatchmakerLeadAssigned notification failed: ' . $e->getMessage());
                }
            }
        }

        if ($statusChanged) {
            MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'status_changed', 'Status changed to ' . Lead::statusLabel($validated['status']) . '.');
            LeadGuard::settleOpenRequest($lead, $validated['status']);
        }

        if ($closeRequested) {
            return back()->with('status', __('db.Close request sent to the admin. The lead stays open until it is approved.'));
        }

        if ($attemptedReassign) {
            return back()->with('status', 'Client updated. Note: this client was created by ' . ($lead->createdBy?->name ?? 'a Nikah Counselor') . ' — it stays assigned to them and can\'t be reassigned to someone else.');
        }

        return back()->with('status', 'Client updated.');
    }

    // Owner, 24 Dec 2026: "Calls Due Today" never went down, because the only
    // way to move a lead on was the full edit form on its own page. This is
    // the one-step "I called them" form on the dashboard / client list:
    // new status + when to call next (+ an optional note on the timeline).
    // An open lead must get a next-call date after today, so it leaves
    // today's list; a closed one (Closed / Not Interested / Wrong Number)
    // needs no date and stops showing up.
    public function quickUpdate(Request $request, Lead $lead)
    {
        \App\Models\Lead::mapRetiredStatus($request);
        $this->authorizeClient($lead);
        LeadGuard::checkProfileStatus($lead, $request->input('status'), 'quick_' . $lead->id);

        $closing = in_array($request->input('status'), Lead::NO_FOLLOW_UP_STATUSES, true);

        // Own error bag per lead, so the message shows under the right row.
        $validated = $request->validateWithBag('quick_' . $lead->id, [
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
            if (mb_strlen($reason) < 10) {
                return back()->withInput()->withErrors(['close_reason' => LeadGuard::reasonError()->errors()['close_reason'][0]], 'quick_' . $lead->id);
            }
            LeadGuard::requestClose($lead, $validated['status'], $reason);
            if (!empty($validated['call_note'])) {
                MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'call_logged', 'Call logged. Note: ' . $validated['call_note']);
            }

            return back()->with('status', __('db.Close request sent to the admin. The lead stays open until it is approved.'));
        }

        $oldStatus = $lead->status;
        if (!$closing) {
            try {
                LeadGuard::countFollowUp($lead, $validated['status']);
            } catch (\Illuminate\Validation\ValidationException $e) {
                return back()->withInput()->withErrors($e->errors(), 'quick_' . $lead->id);
            }
        }
        $lead->update([
            'status' => $validated['status'],
            'next_follow_up_at' => $closing ? null : $validated['next_follow_up_at'],
        ]);

        $parts = [];
        if ($oldStatus !== $validated['status']) {
            $parts[] = 'Status changed to ' . Lead::statusLabel($validated['status']) . '.';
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

        return back()->with('status', __('db.Saved for :name.', ['name' => $lead->name]));
    }

    // Owner, 28 Dec 2026: "My reopen requests" (same list as the NC app).
    public function reopenRequests()
    {
        $requests = \App\Support\LeadReopen::forCounselor(auth()->user());

        return view('matchmaker.clients.reopen-requests', compact('requests'));
    }

    // Owner, 25 Dec 2026: every Call / WhatsApp tap is recorded with who and
    // when (LeadGuard::logContact); a New lead becomes Contacted.
    public function contactAction(Request $request, Lead $lead)
    {
        $this->authorizeClient($lead);
        $validated = $request->validate(['action' => ['required', 'in:'.implode(',', LeadGuard::CONTACT_ACTIONS)]]);

        LeadGuard::logContact($lead, $validated['action']);

        return response()->json(['ok' => true, 'status' => $lead->fresh()->status]);
    }

    public function convert(Lead $lead)
    {
        $this->authorizeClient($lead);

        if ($lead->isConverted()) {
            return back()->with('error', 'This lead has already been converted.');
        }

        session()->forget($this->wizardSessionKey());

        // The client already has a Sallaamti account with this number / email
        // (29 Dec 2026, App\Support\WizardExistingAccount): link its profile,
        // or make the profile on that account instead of a new login.
        $account = \App\Support\WizardExistingAccount::forLead($lead);
        if ($account && $account->nikahProfile) {
            if ($refusal = \App\Support\WizardExistingAccount::linkProfile($lead, $account->nikahProfile)) {
                return back()->with('error', $refusal);
            }

            return redirect()->route('matchmaker.clients.show', $lead)->with('status', \App\Support\WizardExistingAccount::linkedMessage($account->nikahProfile));
        }
        if ($account) {
            session(["{$this->wizardSessionKey()}.existing_user_id" => $account->id]);
        }

        // Tracked so finalize() can link the finished profile straight back
        // to this Lead automatically — previously the matchmaker had to
        // remember to come back and use "Already have a profile for them?"
        // to connect the two manually.
        session(["{$this->wizardSessionKey()}.lead_id" => $lead->id]);

        $this->saveWizardStep('account', [
            'name' => $account?->name ?: $lead->name,
            'identifier' => $account ? ($account->email ?: $account->phone) : ($lead->email ?: $lead->phone),
            'gender' => $account?->gender ?: $lead->gender,
        ]);

        MatchmakingTimelineEvent::log($lead, null, 'registration_started', 'Nikah Counselor started assisted registration.' . ($account ? ' (on the client\'s existing Sallaamti account)' : ''));

        return redirect()->route('matchmaker.nikah.profiles.create.step', 'account')
            ->with('status', "Continue registering {$lead->name} below — their details are pre-filled. Come back to this client afterward to link the finished profile.");
    }

    public function linkProfile(Request $request, Lead $lead)
    {
        $this->authorizeClient($lead);

        $validated = $request->validate(['nikah_profile_id' => ['required', 'exists:nikah_profiles,id']]);

        // A profile already linked to another client stays with that client:
        // linking it here would hand this counselor someone else's client
        // (and act-on-behalf rights over them).
        // 25 Dec 2026: also only the same person's profile (phone/email
        // match) or one this counselor registered (LeadGuard::linkRefusal).
        if ($refusal = LeadGuard::linkRefusal($lead, NikahProfile::findOrFail($validated['nikah_profile_id']))) {
            return back()->with('error', $refusal);
        }

        $lead->update(['nikah_profile_id' => $validated['nikah_profile_id'], 'status' => \App\Models\Lead::statusForLinkedProfile((int) $validated['nikah_profile_id'])]);

        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'profile_linked', 'Sallaamti Nikah profile linked to this client.');

        return back()->with('status', 'Client linked to the Nikah profile.');
    }

    public function addToShortlist(Request $request, Lead $lead)
    {
        $this->authorizeClient($lead);
        if ($blocked = $this->ensureClientVerified($lead)) {
            return $blocked;
        }

        $validated = $request->validate([
            'nikah_profile_id' => ['required', 'exists:nikah_profiles,id'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($refusal = $this->candidateRefusal($lead, (int) $validated['nikah_profile_id'])) {
            return back()->with('error', $refusal);
        }

        $item = LeadShortlistItem::firstOrCreate(
            ['lead_id' => $lead->id, 'nikah_profile_id' => $validated['nikah_profile_id']],
            ['note' => $validated['note'] ?? null, 'created_by' => auth()->id()]
        );

        if ($item->wasRecentlyCreated) {
            $candidate = NikahProfile::find($validated['nikah_profile_id']);
            MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'candidate_shortlisted', "Candidate {$candidate?->public_token} shortlisted.");
        }

        return back()->with('status', 'Added to shortlist.');
    }

    public function removeFromShortlist(Lead $lead, LeadShortlistItem $item)
    {
        $this->authorizeClient($lead);
        abort_unless((int) $item->lead_id === (int) $lead->id, 404);

        $item->delete();

        return back()->with('status', 'Removed from shortlist.');
    }

    // --- Requirements (spec doc §10-12) ---

    public function saveRequirement(Request $request, Lead $lead)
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

        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'requirements_saved', 'Nikah counseling requirements ' . ($requirement->wasRecentlyCreated ? 'created' : 'updated') . '.', [
            'item_count' => count($validated['items'] ?? []),
        ]);

        return back()->with('status', 'Requirements saved.');
    }

    // --- Consent (spec doc §14-15) ---
    //
    // A recorded moment, not a live checkbox — the matchmaker gets consent
    // verbally, over WhatsApp, or in person, and logs it here. An active
    // "matchmaking_participation" consent gates createBatch() below; the
    // other types are informational records only, not currently enforced
    // anywhere else, so recording them never blocks any existing action.

    public function recordConsent(Request $request, Lead $lead)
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

        return back()->with('status', 'Consent recorded.');
    }

    // Instead of the matchmaker just asserting consent happened, this asks
    // the client to confirm it themselves through their own progress link
    // — the real requester→recipient→confirm flow the platform was
    // missing. recordConsent() above is untouched for the genuinely
    // verbal/phone/in-person cases where that's how consent actually
    // happened.
    public function requestConsent(Request $request, Lead $lead)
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
            return back()->with('status', "Already waiting on {$lead->name} to confirm this.");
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

        return back()->with('status', "Consent request sent — {$lead->name} will be notified in the Sallaamti app.");
    }

    public function revokeConsent(Lead $lead, MatchmakingConsent $consent)
    {
        $this->authorizeClient($lead);
        abort_unless((int) $consent->lead_id === (int) $lead->id, 404);
        abort_if(!$consent->isActive(), 422, 'This consent was already revoked.');

        $consent->update(['revoked_at' => now(), 'revoked_by' => auth()->id()]);

        MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'consent_revoked', MatchmakingConsent::TYPES[$consent->consent_type] . ' consent revoked.');

        return back()->with('status', 'Consent revoked.');
    }

    // --- Proposal Batches (spec doc §20-24) ---

    public function createBatch(Lead $lead)
    {
        $this->authorizeClient($lead);
        if (!$lead->nikah_profile_id) {
            return back()->with('error', __('db.This client needs a linked Nikah profile before a proposal batch can be sent to them.'));
        }
        if ($blocked = $this->ensureClientVerified($lead)) {
            return $blocked;
        }
        // Owner (28 Nov 2026): no separate Consent step any more — it's
        // obtained at registration / the customer-service verification call
        // and recorded here automatically (same as the NC app's API).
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

        return redirect()->route('matchmaker.clients.show', $lead)->with('status', "Proposal Batch #{$batchNumber} started — add candidates below.");
    }

    public function addProposal(Request $request, Lead $lead, ProposalBatch $batch)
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
            return back()->with('error', $refusal);
        }

        if ($batch->proposals()->count() >= 5) {
            return back()->with('error', 'A proposal batch is capped at 5 curated candidates — create a new batch for more.');
        }

        MatchProposal::firstOrCreate(
            ['proposal_batch_id' => $batch->id, 'candidate_profile_id' => $validated['candidate_profile_id']],
            ['match_reasons' => $validated['match_reasons'] ?? null, 'internal_notes' => $validated['internal_notes'] ?? null]
        );

        return back()->with('status', 'Candidate added to the batch.');
    }

    public function removeProposal(Lead $lead, ProposalBatch $batch, MatchProposal $proposal)
    {
        $this->authorizeClient($lead);
        abort_unless((int) $batch->lead_id === (int) $lead->id && (int) $proposal->proposal_batch_id === (int) $batch->id, 404);
        abort_unless($batch->status === 'draft', 422);

        $proposal->delete();

        return back()->with('status', 'Candidate removed from the batch.');
    }

    // Just flips every candidate in the batch to 'sent' — no per-candidate
    // link to generate any more. The client reviews and responds to each
    // one from their own one standing progress link instead (see
    // Public\MatchmakingProgressController::respondToProposal()).
    public function sendBatch(Lead $lead, ProposalBatch $batch)
    {
        $this->authorizeClient($lead);
        abort_unless((int) $batch->lead_id === (int) $lead->id, 404);

        // A second click (or a stale tab) used to send it again, which reset
        // every candidate the client had already answered back to "sent".
        // 'ready' = sent back by admin (ProposalBatchApprovalController::reject).
        if (!in_array($batch->status, ['draft', 'ready'], true)) {
            return back()->with('error', __('db.This batch was already sent.'));
        }
        if ($blocked = $this->ensureClientVerified($lead)) {
            return $blocked;
        }

        if ($batch->proposals()->count() === 0) {
            return back()->with('error', 'Add at least one candidate before sending.');
        }

        if ($lead->nikah_package_id && $lead->packageExpired()) {
            return back()->with('error', "This client's {$lead->nikahPackage->name} package expired on {$lead->package_expires_at->format('d M Y')} — renew it (in the admin lead page) before sending more proposals.");
        }

        $remaining = $lead->remainingProposalAllowance();
        if ($remaining !== null && $batch->proposals()->count() > $remaining) {
            $word = $remaining === 1 ? 'proposal' : 'proposals';
            return back()->with('error', "This client's {$lead->nikahPackage->name} package only has {$remaining} {$word} remaining, but this batch has {$batch->proposals()->count()}. Remove some candidates, or ask an admin to upgrade/renew the package.");
        }

        // The one shared "send" (also used by the NC app and admin approval).
        app(ProposalBatchDispatcher::class)->dispatch($batch);

        return back()->with('status', "Batch #{$batch->batch_number} marked as sent — {$lead->name} will be notified in the Sallaamti app.");
    }

    // Same as Api\V1\Matchmaker\ClientController::setLoginPassword() — see
    // that method's comment for why this exists. Kept as a plain redirect
    // (not an inline flash of the password itself) so the counselor still
    // has to copy it from wherever they typed/generated it before
    // submitting; nothing sensitive round-trips back through the session.
    public function setLoginPassword(Request $request, Lead $lead)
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

        return back()->with('status', 'Login password set — share it with the client now.');
    }

    // Status choices for the edit form. A team manager may pick anything; a
    // plain counselor never "Verified" (customer service sets that), unless
    // the lead already is Verified, so saving the form keeps working.
    public function statusesForForm(Lead $lead): array
    {
        if ($this->canManageTeam() || $lead->status === 'verified') {
            return Lead::statusKeys();
        }

        return array_values(array_diff(Lead::statusKeys(), ['verified']));
    }

    // Owner, 28 Nov 2026: a counselor doesn't work a client (shortlist,
    // proposals) until customer service has verified them. The NC app locks
    // those tabs; this is the same rule on the web panel, enforced here too.
    // A team manager (admin / leads.manage) is not held to it.
    private function ensureClientVerified(Lead $lead): ?\Illuminate\Http\RedirectResponse
    {
        if ($this->canManageTeam() || NcClientState::verificationState($lead) === 'verified') {
            return null;
        }

        return back()->with('error', __('db.This client is not verified yet. Customer service verifies them first; then you can build the shortlist and send proposals.'));
    }

    // Candidates come from the same pool the suggestions use, never any
    // profile id. A team manager may pick any matchmakerVisible() profile;
    // a plain counselor only one that fits this client's requirements
    // (owner, 24 Dec 2026, see App\Support\ClientCandidatePool). Returns
    // the reason when refused.
    private function candidateRefusal(Lead $lead, int $profileId): ?string
    {
        if ($this->canManageTeam()) {
            return NikahProfile::matchmakerVisible()->whereKey($profileId)->exists()
                ? null
                : __('db.That profile is not available for matchmaking.');
        }

        $lead->loadMissing(['nikahProfile', 'requirement.items']);
        if (ClientCandidatePool::allows($lead, $profileId)) {
            return null;
        }

        return ClientCandidatePool::blockMessage(ClientCandidatePool::blockReason($lead))
            ?? __("db.This profile does not match this client's requirements.");
    }

    private function authorizeClient(Lead $lead): void
    {
        if ($this->canManageTeam()) {
            return;
        }

        // Loose-but-safe: a lead's own list view filters with a plain SQL
        // WHERE (MySQL coerces "253" and 253 as equal), but this is a PHP
        // comparison — some accounts had assigned_to matching in the list
        // yet still 403ing here, which only makes sense if the two sides
        // were the same ID as different PHP types. (int) on both sides
        // makes the comparison match what the list already showed, and
        // stays safe since a real ID is never 0.
        abort_unless((int) $lead->assigned_to === (int) auth()->id(), 403, 'This client is assigned to another Nikah Counselor, so it\'s hidden from your account for privacy. If this client should be yours, ask your admin to reassign it to you — or, if you need to see every counselor\'s clients, ask admin to grant your account the "leads.manage" permission.');
    }

    // A plain counselor's own client is permanently theirs — reassigning it
    // away is what left them 403'd trying to open a client they created
    // themselves. A client created by an admin or a leads.manage holder (a
    // "Senior Matchmaker") stays freely reassignable, since neither of
    // those is a specific counselor losing "their" client.
    private function isLockedToCreator(Lead $lead): bool
    {
        $creator = $lead->createdBy;

        return $creator !== null && !$creator->hasRole('admin') && !$creator->can('leads.manage');
    }
}
