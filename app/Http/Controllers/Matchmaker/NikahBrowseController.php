<?php

namespace App\Http\Controllers\Matchmaker;

use App\Http\Controllers\Concerns\SendsNikahInterest;
use App\Http\Controllers\Concerns\SubmitsNikahPayment;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\MatchmakingTimelineEvent;
use App\Models\NikahContactRequest;
use App\Models\NikahInterest;
use App\Models\NikahProfile;
use App\Services\ImageOptimizer;
use App\Support\ClientCandidatePool;
use App\Support\CountryStates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// A matchmaker can browse every profile to help arrange matches, but never
// sees identity-revealing fields (CNIC, photo) or a way to contact either
// party directly — they request contact details from admin per profile, and
// only admin decides whether to grant it. Keeps the matchmaker facilitating
// rather than directly involved with both parties.
class NikahBrowseController extends Controller
{
    use SubmitsNikahPayment, SendsNikahInterest;


    public function index(Request $request)
    {
        // Owner, 24 Dec 2026: no free browse for a plain counselor. They add
        // profiles only from a verified client's Shortlist, where only
        // candidates matching that client's requirements are listed.
        if (!ClientCandidatePool::bypasses()) {
            return redirect()->route('matchmaker.clients.index')
                ->with('status', ClientCandidatePool::blockMessage('no_client'));
        }

        $query = NikahProfile::with('user')->matchmakerVisible();

        // Deliberately NOT a name/email/phone search like admin's — those
        // fields are never shown to a matchmaker on this page at all (see
        // this controller's own privacy note), so searching by them would
        // let a matchmaker fish out a specific person's profile by name
        // even though it's hidden everywhere else here. A profile ID is the
        // one identifier that's already meant to be shared externally (see
        // NikahProfile::shareSummary()'s "Profile #" line).
        if ($request->filled('search')) {
            $possibleId = ltrim(trim($request->search), '#');
            $query->where('id', ctype_digit($possibleId) ? $possibleId : 0);
        }
        if ($request->filled('verification_status')) {
            $query->where('verification_status', $request->verification_status);
        }
        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }

        if ($request->filled('gender')) {
            $query->whereHas('user', fn ($q) => $q->where('gender', $request->gender));
        }
        if ($request->filled('city')) {
            $query->where('city', 'like', '%' . $request->city . '%');
        }
        if ($request->filled('sect')) {
            $query->where('sect', 'like', '%' . $request->sect . '%');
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
        if ($request->filled('education')) {
            $query->where('education', $request->education);
        }
        if ($request->filled('country')) {
            $query->where('country', $request->country);
        }
        if ($request->filled('state')) {
            $query->where('state', 'like', '%' . $request->state . '%');
        }

        $profiles = $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        $countries = CountryStates::countries();
        $educationLevels = array_values(array_diff(\App\Support\NikahOptions::EDUCATION_LEVELS, ['Other']));

        return view('matchmaker.nikah.index', compact('profiles', 'countries', 'educationLevels'));
    }

    // A matchmaker previously had no way to see their own request history
    // in one place — only a per-profile status on show() above, or the
    // three-number summary on their dashboard. This is the "My Requests"
    // list that summary was missing a link to.
    public function myRequests()
    {
        $requests = NikahContactRequest::with('profile.user')
            ->where('requested_by', Auth::id())
            ->latest()
            ->paginate(20);

        return view('matchmaker.nikah.requests', compact('requests'));
    }

    // Browse only lists matchmakerVisible() profiles, but this page took any
    // id: a confidential, suspended or unverified profile opened by typing
    // its number. Now: a visible profile, or one this counselor acts for.
    private function ensureViewable(NikahProfile $profile): void
    {
        if (auth()->user()->hasRole('admin') || auth()->user()->can('leads.manage')) {
            return;
        }
        // Customer service verifies every client, so she opens any profile.
        if (\App\Support\CustomerService::isCsr(auth()->user())) {
            return;
        }

        // Owner, 24 Dec 2026: only their own client's profile, or a
        // candidate tied to (or matching) one of their verified clients.
        abort_unless(ClientCandidatePool::visibleTo(auth()->user(), $profile), 404);
    }

    public function show(NikahProfile $profile)
    {
        $this->ensureViewable($profile);

        $existingRequest = NikahContactRequest::where('nikah_profile_id', $profile->id)
            ->where('requested_by', Auth::id())
            ->latest()
            ->first();

        $canActOnBehalf = Auth::user()->hasRole('admin')
            || (int) $profile->created_by === (int) Auth::id()
            || Lead::where('nikah_profile_id', $profile->id)->where('assigned_to', Auth::id())->exists();

        $pendingReceivedInterests = $canActOnBehalf
            ? $profile->receivedInterests()->where('status', 'pending')->with('sender.user')->latest()->get()
            : collect();

        $linkedLead = $canActOnBehalf ? Lead::where('nikah_profile_id', $profile->id)->first() : null;

        return view('matchmaker.nikah.show', compact('profile', 'existingRequest', 'canActOnBehalf', 'pendingReceivedInterests', 'linkedLead'));
    }

    public function requestContact(NikahProfile $profile)
    {
        $this->ensureViewable($profile);

        $pending = NikahContactRequest::where('nikah_profile_id', $profile->id)
            ->where('requested_by', Auth::id())
            ->whereIn('status', ['pending', 'approved'])
            ->exists();

        if ($pending) {
            return back()->with('error', 'You already have a request on file for this profile.');
        }

        NikahContactRequest::create([
            'nikah_profile_id' => $profile->id,
            'requested_by' => Auth::id(),
            'status' => 'pending',
        ]);

        return back()->with('status', 'Contact request sent to admin for review.');
    }

    // Lets a matchmaker relay a client's payment receipt directly — same
    // outcome as the client submitting it themselves (status → 'submitted',
    // straight into Admin\NikahPaymentAdminController's normal review
    // queue, never auto-confirmed). Reachable from this profile's own page
    // and from the client's page in the Match Maker Desk (both point here).
    public function submitPayment(Request $request, NikahProfile $profile)
    {
        // Same rule as the NC app (audit CS4): customer service always may,
        // a counselor only while services.nikah.nc_collects_verification_fee is on.
        abort_unless(auth()->user()->hasRole('admin') || \App\Support\CustomerService::canCollectFee(auth()->user()), 403, 'The verification fee is collected by customer service, not by Nikah Counselors.');
        $this->authorizePaymentSubmission($profile);

        abort_if($profile->payment_status === 'confirmed', 422, 'Payment is already confirmed for this profile.');

        $fee = $profile->applicableVerificationFee();
        abort_if($fee <= 0, 422, 'No verification fee applies to this profile — nothing to submit.');

        $validated = $request->validate([
            'payment_method' => ['required', 'in:jazzcash,bank_transfer'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'payment_screenshot' => ['required', 'image', 'max:4096'],
        ]);

        $screenshotPath = ImageOptimizer::store($request->file('payment_screenshot'), 'nikah/payments', 'private');

        $this->recordNikahPaymentSubmission($profile, $validated['payment_method'], $validated['payment_reference'] ?? null, $screenshotPath);

        $lead = Lead::where('nikah_profile_id', $profile->id)->first();
        if ($lead) {
            MatchmakingTimelineEvent::log($lead, $profile, 'payment_submitted', 'Payment proof submitted for admin review.');
        }

        return back()->with('status', 'Payment proof submitted — our team will confirm it shortly.');
    }

    // A matchmaker's client may not check their own account often — this
    // lets the assigned/registering matchmaker respond to an interest their
    // client received exactly as if the client had done it themselves (same
    // acceptNikahInterest()/declineNikahInterest() trait methods the
    // self-service NikahInterestController uses — same contact-reveal and
    // guardian-messaging behavior, same mutual-interest notification).
    public function acceptInterestOnBehalf(NikahInterest $interest)
    {
        $this->authorizeActionOnBehalf($interest->receiver);

        abort_if($interest->status !== 'pending', 422, 'This interest has already been responded to.');
        abort_unless($interest->receiver->canInteract(), 422, "This client's own profile must be verified and payment confirmed before accepting interests.");

        $this->acceptNikahInterest($interest);

        return back()->with('status', "Interest accepted on the client's behalf — contact details are now visible to both sides.");
    }

    public function declineInterestOnBehalf(NikahInterest $interest)
    {
        $this->authorizeActionOnBehalf($interest->receiver);

        abort_if($interest->status !== 'pending', 422, 'This interest has already been responded to.');

        $this->declineNikahInterest($interest);

        return back()->with('status', "Interest declined on the client's behalf.");
    }

    // Only a matchmaker who actually walked this person in, or who is the
    // assigned matchmaker for a client this profile is linked to, can act
    // on their behalf (submit payment, respond to interests) — not any
    // matchmaker for any profile in the system.
    private function authorizeActionOnBehalf(NikahProfile $profile): void
    {
        if (auth()->user()->hasRole('admin')) {
            return;
        }

        // Registered by me, unless the client's lead now sits with another
        // counselor (27 Dec 2026), or my assigned lead's profile.
        $mine = in_array((int) $profile->id, \App\Support\ClientCandidatePool::clientProfileIds(auth()->user()), true);

        abort_unless($mine, 403, 'You can only act on behalf of clients you registered or are assigned to. If this profile should be yours, ask your admin to reassign the linked client to you.');
    }

    private function authorizePaymentSubmission(NikahProfile $profile): void
    {
        // Customer service uploads receipts for any client (office staff).
        if (\App\Support\CustomerService::isCsr(auth()->user())) {
            return;
        }
        $this->authorizeActionOnBehalf($profile);
    }
}
