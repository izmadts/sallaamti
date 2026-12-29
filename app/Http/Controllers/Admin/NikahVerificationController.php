<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ValidatesNikahProfile;
use App\Http\Controllers\Controller;
use App\Models\MatchmakerApplication;
use App\Models\NikahContactRequest;
use App\Models\NikahProfile;
use App\Services\ImageOptimizer;
use App\Support\CountryStates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class NikahVerificationController extends Controller
{
    use ValidatesNikahProfile;

    // Walk-in profile creation moved to NikahProfileWizardController (step
    // wizard, same session-per-step pattern as the member-facing Nikah
    // wizard) — see routes/web.php's admin.nikah.profiles.create.* group.

    // Real-admin-only (route middleware is `admin.only`, not a permission a
    // matchmaker could ever hold) — a matchmaker requests, only admin decides.
    // General "things a counselor asked admin to act on" hub — one URL, a
    // tab per request type (?type=contact|card), rather than a separate
    // page per type. Contact requests were here first; card-dispatch
    // requests (from the app's "Request Card Dispatch" button) joined it
    // as the second tab instead of getting their own standalone page.
    public function contactRequests(Request $request)
    {
        $type = $request->query('type', 'contact');

        $pendingContactCount = NikahContactRequest::where('status', 'pending')->count();
        $pendingCardCount = MatchmakerApplication::whereNotNull('card_requested_at')->whereNull('card_dispatched_at')->count();

        if ($type === 'card') {
            $cardRequests = MatchmakerApplication::whereNotNull('card_requested_at')
                ->orderByRaw('card_dispatched_at is not null')
                ->orderByDesc('card_requested_at')
                ->paginate(20);

            return view('admin.nikah.contact-requests', [
                'type' => 'card',
                'cardRequests' => $cardRequests,
                'pendingContactCount' => $pendingContactCount,
                'pendingCardCount' => $pendingCardCount,
            ]);
        }

        $requests = NikahContactRequest::with(['profile.user', 'requester', 'lead.nikahPackage'])
            ->orderByRaw("status = 'pending' desc")
            ->latest()
            ->paginate(20);

        $requesterIds = $requests->pluck('requested_by')->unique()->filter()->values();

        // Tier/code per requester, batched to avoid an N+1 per row — gives
        // admin the counselor's seniority at a glance and a "View Counselor"
        // link, same as the Card Dispatch tab already has. Deliberately NOT
        // filtered to status=certified any more: a requester whose
        // application was since rejected/withdrawn, or who still holds the
        // matchmaker role from before being deactivated, is exactly the
        // case an admin needs to trace here — hiding their application the
        // moment it stops being 'certified' made it impossible to tell
        // "who is this and why can they still request contact" from this
        // page at all.
        $applications = MatchmakerApplication::whereIn('user_id', $requesterIds)
            ->get()
            ->keyBy('user_id');

        // Each counselor's approve/deny/pending counts across their ENTIRE
        // history (not just this page) — a quick pattern check, e.g. a
        // counselor with an unusually high denied count or request volume.
        $historyCounts = NikahContactRequest::whereIn('requested_by', $requesterIds)
            ->selectRaw('requested_by, status, count(*) as total')
            ->groupBy('requested_by', 'status')
            ->get()
            ->groupBy('requested_by')
            ->map(fn ($rows) => $rows->pluck('total', 'status'));

        return view('admin.nikah.contact-requests', [
            'type' => 'contact',
            'requests' => $requests,
            'applications' => $applications,
            'historyCounts' => $historyCounts,
            'pendingContactCount' => $pendingContactCount,
            'pendingCardCount' => $pendingCardCount,
        ]);
    }

    public function approveContactRequest(NikahContactRequest $contactRequest)
    {
        $contactRequest->update([
            'status' => 'approved',
            'decided_by' => auth()->id(),
            'decided_at' => now(),
        ]);

        return back()->with('status', 'Contact request approved — the matchmaker can now see this profile\'s guardian contact.');
    }

    public function denyContactRequest(Request $request, NikahContactRequest $contactRequest)
    {
        $validated = $request->validate(['admin_notes' => ['nullable', 'string', 'max:500']]);

        $contactRequest->update([
            'status' => 'denied',
            'admin_notes' => $validated['admin_notes'] ?? null,
            'decided_by' => auth()->id(),
            'decided_at' => now(),
        ]);

        return back()->with('status', 'Contact request denied.');
    }

    public function index(Request $request)
    {
        $stats = [
            'total' => NikahProfile::count(),
            'verified' => NikahProfile::where('verification_status', 'verified')->count(),
            'pending' => NikahProfile::where('verification_status', 'pending')->count(),
            'rejected' => NikahProfile::where('verification_status', 'rejected')->count(),
            'pending_payments' => NikahProfile::where('payment_status', 'submitted')->count(),
            'male' => NikahProfile::whereHas('user', fn($q) => $q->where('gender', 'male'))->count(),
            'female' => NikahProfile::whereHas('user', fn($q) => $q->where('gender', 'female'))->count(),
            'new_this_week' => NikahProfile::where('created_at', '>=', now()->subDays(7))->count(),
        ];

        $query = NikahProfile::with(['user', 'moderationNotes.admin']);

        // Filter by verification status
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('verification_status', $request->status);
        }

        // Filter by gender (via related user)
        if ($request->filled('gender')) {
            $query->whereHas('user', function ($q) use ($request) {
                $q->where('gender', $request->gender);
            });
        }

        // Lets an admin jump straight to "payment confirmed, not yet
        // approved" (or still-pending/rejected payments) right after
        // confirming one — otherwise the just-paid profile is just
        // somewhere in the full latest-first list with no way to narrow
        // down to it quickly.
        if ($request->filled('payment_status') && $request->payment_status !== 'all') {
            $query->where('payment_status', $request->payment_status);
        }

        // Lets an admin find profiles no one has promoted anywhere yet
        // (manual WhatsApp/Facebook card share, or the one-click auto-post
        // to Facebook/Instagram/etc — both log a NikahProfileShare row, see
        // NikahVerificationController::recordShare()/shareToSocial()), so
        // the backlog of never-shared profiles doesn't just get lost once
        // the list grows past the first page.
        if ($request->filled('shared') && $request->shared !== 'all') {
            if ($request->shared === 'not_shared') {
                $query->whereDoesntHave('shares');
            } elseif ($request->shared === 'shared') {
                $query->whereHas('shares');
            }
        }

        // Search by name, email, city, or CNIC number
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('city', 'like', "%{$search}%")
                    ->orWhere('cnic_number', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        // Payment confirmed + verification still pending is exactly the
        // "ready to approve right now" queue — surface it ahead of
        // everything else (newest first within that) instead of leaving it
        // mixed into the plain latest-first list, where it can be pages
        // behind brand-new unpaid signups.
        $profiles = $query
            ->orderByRaw("(payment_status = 'confirmed' and verification_status = 'pending') desc")
            ->latest()
            ->paginate(10)
            ->withQueryString();

        // Guardian-phone reuse is a soft fraud signal, not a hard block —
        // siblings can legitimately share one guardian's contact number, so
        // this is surfaced for admin judgment rather than validated away.
        $guardianContactCounts = NikahProfile::whereIn('guardian_contact', $profiles->pluck('guardian_contact')->filter())
            ->selectRaw('guardian_contact, count(*) as total')
            ->groupBy('guardian_contact')
            ->having('total', '>', 1)
            ->pluck('total', 'guardian_contact');

        return view('admin.nikah.nikah-verifications', compact('profiles', 'stats', 'guardianContactCounts'));
    }

    // A lightweight, browsable roster of every Nikah profile — separate from
    // the moderation-queue-style `index()` above, which is cluttered with
    // approve/reject/CNIC-review actions and isn't meant for just looking
    // someone up.
    public function directory(Request $request)
    {
        $query = NikahProfile::with('user');

        if ($request->filled('search')) {
            // Accepts a bare or "#"-prefixed profile ID (as it now appears
            // on the profile's own share summary — see NikahProfile::
            // shareSummary()) alongside the existing name/email/phone/city
            // search, so pasting one straight from a shared WhatsApp
            // message finds the exact profile instead of a same-city list.
            $search = trim($request->search);
            $possibleId = ltrim($search, '#');

            $query->where(function ($q) use ($search, $possibleId) {
                $q->where('city', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });

                if (ctype_digit($possibleId)) {
                    $q->orWhere('id', $possibleId);
                }
            });
        }

        if ($request->filled('gender')) {
            $query->whereHas('user', fn ($q) => $q->where('gender', $request->gender));
        }

        if ($request->filled('verification_status')) {
            $query->where('verification_status', $request->verification_status);
        }

        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }

        if ($request->filled('active')) {
            $query->where('is_active', $request->active === 'active');
        }

        if ($request->filled('shared')) {
            if ($request->shared === 'not_shared') {
                $query->whereDoesntHave('shares');
            } elseif ($request->shared === 'shared') {
                $query->whereHas('shares');
            }
        }

        // Match-finding filters — on top of the moderation-focused ones
        // above, so an admin or Nikah Counselor can narrow down to
        // actual candidates for a specific client, not just manage queue
        // state.
        if ($request->filled('city')) {
            $query->where('city', 'like', '%' . $request->city . '%');
        }
        if ($request->filled('sect')) {
            $query->where('sect', $request->sect);
        }
        if ($request->filled('education')) {
            $query->where('education', $request->education);
        }
        if ($request->filled('marital_status')) {
            $query->where('marital_status', $request->marital_status);
        }
        if ($request->filled('min_age')) {
            $query->where('age', '>=', $request->min_age);
        }
        if ($request->filled('max_age')) {
            $query->where('age', '<=', $request->max_age);
        }
        if ($request->filled('country')) {
            $query->where('country', $request->country);
        }
        if ($request->filled('state')) {
            $query->where('state', 'like', '%' . $request->state . '%');
        }

        // Only a fixed set of page sizes, not whatever's in the query string
        // — an admin could otherwise request per_page=999999 and force one
        // request to load the entire table.
        $perPage = in_array((int) $request->get('per_page'), [10, 25, 50, 100], true)
            ? (int) $request->per_page
            : 25;

        // Counselor filter + column (audit P2, 25 Dec 2026)
        if ($request->input('counselor') === 'none') {
            $query->whereNotIn('id', \App\Models\Lead::whereNotNull('nikah_profile_id')->whereNotNull('assigned_to')->select('nikah_profile_id'));
        } elseif ($request->filled('counselor')) {
            $query->whereIn('id', \App\Models\Lead::where('assigned_to', $request->counselor)->whereNotNull('nikah_profile_id')->select('nikah_profile_id'));
        }

        $profiles = $query->latest()->paginate($perPage)->withQueryString();
        $profileLeads = \App\Models\Lead::with('assignedTo:id,name')
            ->whereIn('nikah_profile_id', $profiles->pluck('id'))
            ->get()->keyBy('nikah_profile_id');
        $counselors = \App\Models\User::role(['matchmaker', 'matchmaker_trainee'])->orderBy('name')->get(['id', 'name']);

        $stats = [
            'total' => NikahProfile::count(),
            'active' => NikahProfile::where('is_active', true)->count(),
            'suspended' => NikahProfile::whereNotNull('suspended_at')->count(),
        ];

        $countries = CountryStates::countries();
        $educationLevels = array_values(array_diff(\App\Support\NikahOptions::EDUCATION_LEVELS, ['Other']));

        return view('admin.nikah.all-profiles', compact('profiles', 'stats', 'countries', 'educationLevels', 'perPage', 'profileLeads', 'counselors'));
    }

    public function show(NikahProfile $profile)
    {
        $profile->load(['user', 'moderationNotes.admin', 'shares.sharedBy']);

        // Guardian-phone reuse is a soft fraud signal (fake matchmakers
        // running several "client" profiles off one contact number), not a
        // hard block — siblings can legitimately share one guardian's
        // number, so this is surfaced for admin judgment, not validated
        // away. See NikahProfile::guardianContactSharedCount().
        $guardianSharedCount = $profile->guardian_contact
            ? NikahProfile::where('guardian_contact', $profile->guardian_contact)->where('id', '!=', $profile->id)->count()
            : 0;

        $connectedSocialPlatforms = \App\Models\SocialAccount::where('status', 'connected')
            ->whereIn('platform', ['facebook', 'instagram', 'threads', 'tiktok', 'twitter'])
            ->pluck('platform')
            ->all();

        return view('admin.nikah.show', compact('profile', 'guardianSharedCount', 'connectedSocialPlatforms'));
    }

    // All OTHER profiles sharing one guardian contact number — the
    // drill-down an admin reaches by clicking the "N profiles share this
    // contact" flag, so they can compare names/cities/ages side by side
    // before deciding whether it's a real family or a fake-matchmaker ring
    // running several "client" profiles off one number.
    public function guardianGroup(string $contact)
    {
        $profiles = NikahProfile::with('user')
            ->where('guardian_contact', $contact)
            ->latest()
            ->get();

        abort_if($profiles->isEmpty(), 404);

        // All created within the same calendar day is a much stronger
        // red flag than the count alone — a real family adds its children's
        // profiles over months/years as each becomes marriage-age, not all
        // in one sitting.
        $allSameDay = $profiles->pluck('created_at')->map->toDateString()->unique()->count() === 1;

        return view('admin.nikah.guardian-group', compact('profiles', 'contact', 'allSameDay'));
    }

    // Complete, irreversible wipe — the user account itself stays intact,
    // only the Nikah profile and everything tied to it (interests, saved
    // profiles, blocks, reports, moderation notes, photos) disappears. The
    // DB rows cascade automatically (all `cascadeOnDelete()`), but the
    // actual files on disk don't, so those must be removed explicitly
    // first — otherwise they'd become permanently orphaned dead weight.
    public function destroy(NikahProfile $profile)
    {
        $profile->load('photos');

        foreach (['photo', 'cnic_front_image', 'cnic_back_image', 'payment_screenshot'] as $field) {
            if ($profile->$field) {
                Storage::disk('private')->delete($profile->$field);
            }
        }

        foreach ($profile->photos as $galleryPhoto) {
            Storage::disk('private')->delete($galleryPhoto->path);
        }

        $memberName = $profile->user?->name ?? 'this profile';
        $profile->delete();

        return redirect()->route('admin.nikah.profiles')
            ->with('status', "Nikah profile and all associated data for {$memberName} permanently deleted.");
    }

    public function contact(Request $request, NikahProfile $profile)
    {
        $request->validate(['message' => ['required', 'string', 'max:2000']]);

        if (!$profile->user) {
            return back()->with('error', 'This profile\'s linked account no longer exists — nothing to message.');
        }

        try {
            $profile->user->notify(new \App\Notifications\NikahAdminMessage($request->message));
        } catch (\Throwable $e) {
            \Log::error('NikahAdminMessage notification failed: ' . $e->getMessage());
            return back()->with('error', 'Could not send the message — check the mail log.');
        }

        $profile->moderationNotes()->create([
            'admin_id' => auth()->id(),
            'note' => "Contacted member: \"{$request->message}\"",
        ]);

        return back()->with('status', 'Message sent to ' . $profile->user->name . '.');
    }

    public function verifyGuardian(NikahProfile $profile)
    {
        $profile->update(['guardian_verified_at' => now()]);

        return back()->with('status', 'Guardian contact marked as verified.');
    }

    public function sendReminder(NikahProfile $profile)
    {
        abort_unless(in_array($profile->payment_status, ['unpaid', 'rejected']), 422, 'This profile is already past the payment step — nothing to remind them about.');

        try {
            $profile->user->notify(new \App\Notifications\NikahProfileCompletionReminder($profile));
        } catch (\Throwable $e) {
            \Log::error('NikahProfileCompletionReminder notification failed: ' . $e->getMessage());
            return back()->with('status', 'Could not send reminder — check the mail log.');
        }

        return back()->with('status', 'Reminder email sent to ' . ($profile->user?->name ?? 'the member') . '.');
    }

    public function bulkRemind(Request $request)
    {
        $request->validate(['profile_ids' => ['required', 'array'], 'profile_ids.*' => ['integer', 'exists:nikah_profiles,id']]);

        $profiles = NikahProfile::whereIn('id', $request->profile_ids)
            ->whereIn('payment_status', ['unpaid', 'rejected'])
            ->get();

        foreach ($profiles as $profile) {
            try {
                $profile->user->notify(new \App\Notifications\NikahProfileCompletionReminder($profile));
            } catch (\Throwable $e) {
                \Log::error('NikahProfileCompletionReminder notification failed: ' . $e->getMessage());
            }
        }

        return back()->with('status', "Reminder sent to {$profiles->count()} profile(s).");
    }

    public function addNote(Request $request, NikahProfile $profile)
    {
        $request->validate(['note' => ['required', 'string', 'max:1000']]);

        $profile->moderationNotes()->create([
            'admin_id' => auth()->id(),
            'note' => $request->note,
        ]);

        return back()->with('status', 'Note added.');
    }

    // Logs that staff posted this profile's share card to an external
    // channel — see NikahProfileShare's own comment for why this exists.
    // Doesn't touch the profile itself, purely a record for staff visibility.
    public function recordShare(Request $request, NikahProfile $profile)
    {
        $validated = $request->validate([
            'channel' => ['required', 'string', Rule::in(array_keys(\App\Models\NikahProfileShare::CHANNELS))],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $profile->shares()->create([
            'shared_by' => auth()->id(),
            'channel' => $validated['channel'],
            'note' => $validated['note'] ?? null,
        ]);

        return back()->with('status', 'Logged — profile #' . $profile->id . ' marked as shared on ' . \App\Models\NikahProfileShare::CHANNELS[$validated['channel']] . '.');
    }

    // One click → posts the profile's generic branded Male/Female card
    // (never the member's real photo) + a short caption to every selected,
    // already-connected platform, reusing the exact same CommunityPost /
    // CommunityPostPublisher pipeline the Community Posts feature already
    // uses — no separate publishing code to maintain. Also drops a row in
    // the Marketing Share Log per platform, same as a manual "Log Share"
    // would, so admins see one combined history regardless of how a share
    // happened.
    public function shareToSocial(Request $request, NikahProfile $profile, \App\Services\CommunityPostPublisher $publisher)
    {
        $connected = \App\Models\SocialAccount::where('status', 'connected')->pluck('platform')->all();

        // 'wall' is always a valid target regardless of SocialAccount
        // connections — it's not an external platform, just "also publish
        // to the in-app Sallaamti Wall" (sometimes that's the only thing
        // wanted, with no external post at all).
        $validated = $request->validate([
            'social_targets' => ['required', 'array', 'min:1'],
            'social_targets.*' => [Rule::in([...$connected, 'wall'])],
        ]);

        // Only real external platforms go on the CommunityPost's own
        // social_targets (what CommunityPostPublisher reads to decide what
        // to actually dispatch) — 'wall' isn't a dispatchable platform, the
        // post already always gets created+published below regardless.
        $externalTargets = array_values(array_diff($validated['social_targets'], ['wall']));

        $gender = $profile->user?->gender === 'female' ? 'female' : 'male';
        $sourcePath = public_path('images/nikah-og-' . $gender . '.png');
        $storedPath = 'community-posts/nikah-profile-' . $profile->id . '-' . time() . '.png';
        \Illuminate\Support\Facades\Storage::disk('public')->put($storedPath, file_get_contents($sourcePath));

        $post = \App\Models\CommunityPost::create([
            'author_id' => auth()->id(),
            'title' => 'Nikah Proposal — ' . ucfirst($gender) . ' (Profile #' . $profile->id . ')',
            'body' => $profile->socialCaption(),
            'photo' => $storedPath,
            'tags' => ['Proposal'],
            'social_targets' => $externalTargets,
            'status' => 'published',
            'published_at' => now(),
        ]);

        if ($externalTargets) {
            $publisher->dispatchSocialPosts($post);
        }

        foreach ($validated['social_targets'] as $platform) {
            $profile->shares()->create([
                'shared_by' => auth()->id(),
                'channel' => $platform,
                'note' => 'Auto-posted via Sallaamti admin',
            ]);
        }

        $labels = collect($validated['social_targets'])->map(fn ($p) => \App\Models\NikahProfileShare::CHANNELS[$p] ?? $p)->implode(', ');

        return back()->with('status', 'Queued for posting to ' . $labels . ' — check Community Posts for delivery status.');
    }

    // Lets staff toggle a client's "visible in search" status on their
    // behalf — previously only the member themselves could do this (see
    // NikahSafetyController::toggleActive()). A separate lever from
    // Suspend: suspension is a one-way moderation action tied to a report,
    // this is the same reversible on/off switch a member has for
    // themselves, just usable by staff for a client who asked them to
    // pause/resume their own visibility.
    public function toggleActive(NikahProfile $profile)
    {
        abort_if($profile->isSuspended(), 422, 'This profile is suspended — unsuspend it first.');

        $profile->update(['is_active' => !$profile->is_active]);

        return back()->with('status', 'Profile is now ' . ($profile->is_active ? 'active and visible in search.' : 'hidden from search.'));
    }

    // Lets staff edit a client's Nikah profile on their behalf — e.g. the
    // client dictated changes over a call/WhatsApp, or a Nikah Counselor is
    // correcting something for a profile they created. Shares the exact
    // same validation rules/field-resolution helpers as the member's own
    // self-service edit (NikahProfileController::edit()/update()) via
    // ValidatesNikahProfile, just scoped to an arbitrary {profile} instead
    // of the authenticated user's own.
    public function edit(NikahProfile $profile)
    {
        return view('admin.nikah.edit', [
            'profile' => $profile,
            'countries' => CountryStates::countries(),
            'countryStates' => CountryStates::map(),
        ]);
    }

    public function update(Request $request, NikahProfile $profile)
    {
        $validated = $this->normalizeNikahInput($this->validateProfile($request, $profile));
        $validated['sect'] = $this->resolveSect($request);
        $validated['language'] = $this->resolveLanguage($request);
        $validated['height'] = $this->resolveHeight($request);
        $validated['allow_photo_sharing'] = $request->has('allow_photo_sharing');
        // Polygamy and ethnicity are no longer on the form (owner, 12 Dec 2026); keep what was stored.
        unset($validated['open_to_polygamy'], $validated['ethnicity']);

        // Gender isn't a NikahProfile column — it lives on the client's
        // account — so this writes it there instead, same as the member's
        // own edit form does for themselves.
        $accountFields = $request->validate(['gender' => ['required', 'in:male,female']]);

        // Email is also an account field, same reasoning — but changing it
        // re-points login/notifications for an account that isn't the
        // acting staff member's own, so it's restricted to super_admin
        // (not even plain admin/matchmaker, who can otherwise reach this
        // same edit form via nikah.manage) rather than exposed to everyone
        // who can edit a profile's other details. A non-super_admin simply
        // never has this field validated or applied, regardless of what a
        // tampered request sends.
        if (auth()->user()->hasRole('super_admin')) {
            $accountFields['email'] = $request->validate([
                'email' => [
                    'nullable', 'string', 'lowercase', 'email', 'max:255',
                    Rule::unique(\App\Models\User::class)->ignore($profile->user_id),
                ],
            ])['email'];
        }

        if ($profile->user) {
            $accountUpdates = array_filter([
                'gender' => $accountFields['gender'] !== $profile->user->gender ? $accountFields['gender'] : null,
                'email' => array_key_exists('email', $accountFields) && $accountFields['email'] !== $profile->user->email ? $accountFields['email'] : null,
            ], fn ($v) => $v !== null);

            if ($accountUpdates) {
                $profile->user->update($accountUpdates);
            }
        }

        try {
            if ($request->hasFile('photo')) {
                $validated['photo'] = ImageOptimizer::store($request->file('photo'), 'nikah/photos', 'private', maxDimension: 1200);
            }
        } catch (\Throwable $e) {
            report($e);
            $message = 'Sorry, we could not save the uploaded photo — please try again in a moment.';

            if ($request->wantsJson()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['photo' => $message]);
            }

            return back()->withInput()->withErrors(['photo' => $message]);
        }

        $profile->update($validated);

        // See nikah/edit.blade.php's script (reused as-is for this admin
        // view) for why this form submits via fetch() and expects JSON back.
        // Customer service saves through here too (Matchmaker\CustomerServiceController):
        // send her back to the matchmaker dashboard, not into /admin.
        $back = request()->routeIs('matchmaker.*')
            ? route('matchmaker.nikah.show', $profile)
            : route('admin.nikah.show', $profile);

        if ($request->wantsJson()) {
            session()->flash('status', __('db.Profile saved.'));

            return response()->json(['redirect' => $back]);
        }

        return redirect()->to($back)->with('status', 'Profile updated.');
    }

    public function bulkApprove(Request $request)
    {
        $request->validate(['profile_ids' => ['required', 'array'], 'profile_ids.*' => ['integer', 'exists:nikah_profiles,id']]);

        $profiles = NikahProfile::whereIn('id', $request->profile_ids)
            ->where('payment_status', 'confirmed')
            ->get();

        foreach ($profiles as $profile) {
            $profile->update(['verification_status' => 'verified', 'rejection_reason' => null, 'matchmaking_opt_in_at' => now()]);
            try {
                $profile->user->notify(new \App\Notifications\NikahProfileVerified());
            } catch (\Throwable $e) {
                \Log::error('NikahProfileVerified notification failed: ' . $e->getMessage());
            }
        }

        $skipped = count($request->profile_ids) - $profiles->count();
        $status = "{$profiles->count()} profile(s) approved.";
        if ($skipped > 0) {
            $status .= " {$skipped} skipped — payment not confirmed yet.";
        }

        return back()->with('status', $status);
    }

    public function approve(NikahProfile $profile)
    {
        \App\Support\ProfileVerification::approve($profile, auth()->user());

        return back()->with('status', 'Profile approved.');
    }

    public function reject(Request $request, NikahProfile $profile)
    {
        $request->validate(['rejection_reason' => 'required|string|max:500']);
        \App\Support\ProfileVerification::reject($profile, $request->rejection_reason, auth()->user());

        return back()->with('status', 'Profile rejected.');
    }
}
