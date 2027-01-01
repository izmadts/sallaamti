<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ValidatesNikahProfile;
use App\Models\NikahProfile;
use App\Models\NikahSavedProfile;
use App\Services\ImageOptimizer;
use App\Services\MetaConversionsApi;
use App\Support\CountryStates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class NikahProfileController extends Controller
{
    use ValidatesNikahProfile;

    public function store(Request $request)
    {
        $validated = $this->validateProfile($request);
        $validated['sect'] = $this->resolveSect($request);
        $validated['language'] = $this->resolveLanguage($request);
        $validated['height'] = $this->resolveHeight($request);
        $validated['user_id'] = Auth::id();

        // CNIC front/back upload retired — only the profile photo is stored
        // as a file here now.
        try {
            if ($request->hasFile('photo')) {
                $validated['photo'] = ImageOptimizer::store($request->file('photo'), 'nikah/photos', 'private', maxDimension: 1200);
            }
        } catch (\Throwable $e) {
            report($e);
            return back()->withInput()->withErrors(['photo' => 'Sorry, we could not save your uploaded photo — please try again in a moment. If this keeps happening, contact support.']);
        }

        $validated['allow_photo_sharing'] = $request->has('allow_photo_sharing');
        $validated['payment_amount'] = NikahProfile::feeForMaritalStatus($validated['marital_status'] ?? null, Auth::user()->gender, $validated['city'] ?? null);
        $validated['public_token'] = Str::random(32);
        $validated['registration_conversion_sent_at'] = now();

        $profile = NikahProfile::create($validated);

        if ($profile->startsPaymentDeadline()) {
            $profile->update(['payment_deadline_at' => now()->addDays(7)]);
        }

        session()->flash('conversion_event', 'nikah_profile_created');

        // Shared with the browser Pixel via the dataLayer push (see
        // partials/gtm-body.blade.php) so Meta can dedupe this CAPI call
        // against whatever Pixel tag fires from the same page load, instead
        // of double-counting one CompleteRegistration.
        $eventId = app(MetaConversionsApi::class)->send('CompleteRegistration', Auth::user(), ['content_name' => 'nikah_profile'], $request);
        MetaConversionsApi::rememberAttribution(Auth::user()->nikahProfile()->first(), $request, 'web');
        session()->flash('conversion_event_data', ['meta_event_id' => $eventId]);

        return redirect()->route('nikah.payment')->with('status', 'Profile submitted! Please complete the verification fee payment to proceed.');
    }

    public function show()
    {
        $profile = Auth::user()->nikahProfile;

        if (!$profile) {
            return redirect()->route('nikah.create');
        }

        // Nothing on this page needs action until the fee is paid — land the
        // member straight on the payment screen (the actual final step) each
        // time they come back to their profile, instead of a "Pay Now" link
        // they have to notice and click themselves.
        if ($profile->payment_status !== 'confirmed') {
            return redirect()->route('nikah.payment');
        }

        if (!$profile->public_token) {
            $profile->update(['public_token' => Str::random(32)]);
        }

        return view('nikah.show', compact('profile'));
    }

    public function edit()
    {
        $profile = Auth::user()->nikahProfile;

        if (!$profile) {
            return redirect()->route('nikah.create');
        }

        return view('nikah.edit', [
            'profile' => $profile,
            'countries' => CountryStates::countries(),
            'countryStates' => CountryStates::map(),
        ]);
    }

    public function update(Request $request)
    {
        $profile = Auth::user()->nikahProfile;
        $validated = $this->normalizeNikahInput($this->validateProfile($request, $profile));
        $validated['sect'] = $this->resolveSect($request);
        $validated['language'] = $this->resolveLanguage($request);
        $validated['height'] = $this->resolveHeight($request);
        $validated['allow_photo_sharing'] = $request->has('allow_photo_sharing');
        // open_to_polygamy is no longer on the form (owner, 12 Dec 2026) and
        // is left as it was stored.
        unset($validated['open_to_polygamy'], $validated['ethnicity']);

        // Gender isn't a NikahProfile column — it lives on the account and
        // is never duplicated. Shown read-only once the account has it; asked
        // here only if it is still missing.
        if (!Auth::user()->gender) {
            $gender = $request->validate(['gender' => ['required', 'in:male,female']])['gender'];
            Auth::user()->update(['gender' => $gender]);
        }

        // CNIC front/back upload retired — only the profile photo is stored
        // as a file here now.
        try {
            if ($request->hasFile('photo')) {
                $validated['photo'] = ImageOptimizer::store($request->file('photo'), 'nikah/photos', 'private', maxDimension: 1200);
            }
        } catch (\Throwable $e) {
            report($e);
            $message = 'Sorry, we could not save your uploaded photo — please try again in a moment. If this keeps happening, contact support.';

            if ($request->wantsJson()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['photo' => $message]);
            }

            return back()->withInput()->withErrors(['photo' => $message]);
        }

        $profile->update($validated);

        if (!empty($validated['city']) && !Auth::user()->city) {
            Auth::user()->update(['city' => $validated['city']]);
        }

        session()->flash('status', 'Profile updated successfully.');

        // See nikah/edit.blade.php's script for why this form submits via
        // fetch(): so a browser-level upload failure (e.g. Chrome's
        // ERR_UPLOAD_FILE_CHANGED) surfaces as this page's own friendly
        // in-place error instead of Chrome's network-error screen.
        if ($request->wantsJson()) {
            return response()->json(['redirect' => route('nikah.show')]);
        }

        return redirect()->route('nikah.show');
    }

    // A profile that hasn't paid its verification fee or hasn't been approved
    // yet can still see and reach out to fully verified members — one-sided
    // and exactly the kind of unvetted access the verification fee and admin
    // review exist to prevent. Gate every browse/view entry point behind
    // "your own profile is paid and verified" instead, with a redirect that
    // sends the member straight to whichever step is actually blocking them.
    protected function browsingBlockedRedirect(?NikahProfile $myProfile)
    {
        if (!$myProfile) {
            return redirect()->route('nikah.create')->with('status', 'Create your Nikah profile first to explore matches.');
        }

        if ($myProfile->payment_status !== 'confirmed') {
            $fee = number_format($myProfile->applicableVerificationFee());
            return redirect()->route('nikah.payment')->with('status', "A small step that protects everyone — we're Pakistan's first Islamic matrimonial platform, built so families can trust every profile they see. The one-time Rs. {$fee} verification fee keeps this space free of fake entries and casual browsing, reserved only for those truly serious about Nikah.");
        }

        if ($myProfile->verification_status !== 'verified') {
            return redirect()->route('nikah.show')->with('status', "Your profile is still awaiting verification by our team. You'll be able to explore matches once it's approved.");
        }

        return null;
    }

    public function browse(Request $request)
    {
        // Redirect guest to register with friendly message
        if (!Auth::check()) {
            return redirect()->route('register')
                ->with('status', 'Please create a free account to browse Nikah profiles.');
        }
        
        // Matching is opposite-gender and reads straight from the account —
        // if it's ever blank (legacy data, or the wizard's own guard was
        // bypassed), `gender != NULL` matches nothing in SQL, so this would
        // otherwise silently show an empty list with no explanation.
        if (!Auth::user()->gender) {
            return redirect()->route('profile.edit')
                ->with('status', 'Please select your gender on your profile first — it\'s needed for Nikah matching.');
        }

        $myProfile = Auth::user()->nikahProfile;

        if ($blocked = $this->browsingBlockedRedirect($myProfile)) {
            return $blocked;
        }

        // Both directions of a block — not just profiles I blocked, but
        // also whoever blocked me, so their card doesn't dead-end into a
        // 404 the moment it's clicked. See NikahBlock::excludedProfileIds().
        $blockedIds = \App\Models\NikahBlock::excludedProfileIds($myProfile->id);

        // Deliberately not filtering on verification_status here — profiles
        // still awaiting admin review show up too (with a "Verification
        // Pending" badge on the card instead of the earned trust badges),
        // otherwise the vast majority of real profiles are invisible until
        // an admin gets to them. is_active/suspended/public are different,
        // genuine safety/privacy concerns and stay enforced.
        $query = NikahProfile::memberSearchable()
            ->where('user_id', '!=', Auth::id())
            ->whereNotIn('id', $blockedIds) // ← correct position: inside the query
            ->whereHas('user', function ($q) {
                $q->where('gender', '!=', Auth::user()->gender);
            })->with(['user', 'photos' => function ($q) {
                $q->where('is_primary', true);
            }]);

        if ($request->filled('city')) {
            $query->where('city', 'like', '%' . $request->city . '%');
        }
        if ($request->filled('state')) {
            $query->where('state', $request->state);
        }
        if ($request->filled('country')) {
            $query->where('country', $request->country);
        }
        if ($request->filled('min_age')) {
            $query->where('age', '>=', $request->min_age);
        }
        if ($request->filled('max_age')) {
            $query->where('age', '<=', $request->max_age);
        }
        if ($request->filled('sect')) {
            $query->where('sect', 'like', '%' . $request->sect . '%');
        }
        if ($request->filled('marital_status')) {
            $query->where('marital_status', $request->marital_status);
        }
        if ($request->filled('education')) {
            $query->where('education', 'like', '%' . $request->education . '%');
        }
        if ($request->filled('language')) {
            $query->where('language', 'like', '%' . $request->language . '%');
        }
        if ($request->filled('family_type')) {
            $query->where('family_type', 'like', '%' . $request->family_type . '%');
        }
        if ($request->filled('min_height') || $request->filled('max_height')) {
            // Height is stored as free text (e.g. 5'8"), not a number, so a
            // min/max range can't be a simple DB comparison — instead, build
            // the fixed list of selectable heights with their inch value,
            // narrow it to the requested range, and match against those
            // exact strings. Any "Other" free-text height falls outside this
            // range filter, same as it always has for the exact-match version.
            $heightInches = [];
            for ($ft = 4; $ft <= 7; $ft++) {
                for ($in = 0; $in <= 11; $in++) {
                    if ($ft === 7 && $in > 0) break;
                    $heightInches[$ft . "'" . $in . '"'] = $ft * 12 + $in;
                }
            }
            $minInches = $heightInches[$request->min_height] ?? min($heightInches);
            $maxInches = $heightInches[$request->max_height] ?? max($heightInches);
            $matchingHeights = array_keys(array_filter($heightInches, fn($inches) => $inches >= $minInches && $inches <= $maxInches));
            $query->whereIn('height', $matchingHeights);
        }
        if ($request->filled('prayer_frequency')) {
            $query->where('prayer_frequency', $request->prayer_frequency);
        }

        // Match % depends on comparing every candidate against the viewer's
        // preferences in PHP, so we cap the working set instead of loading
        // the entire filtered table into memory as the profile count grows.
        // 25 Dec 2026: the working set is the 1,000 most recently active profiles
        // (was the 300 newest, so older profiles never showed), ordered by the
        // Sallaamti Score (match + Quran courses + complete profile + activity).
        $profiles = $query->orderByDesc('last_active_at')->orderByDesc('created_at')->limit(1000)->get();

        // Owner, 1 Jan 2027: only profiles whose requirements the viewer meets.
        $profiles = $profiles->filter(fn ($p) => \App\Support\NikahRequirements::meets($myProfile, $p))->values();

        $profiles = $profiles->map(function ($profile) use ($myProfile) {
            $breakdown = $profile->matchBreakdownWith($myProfile);
            $profile->match_percentage = $breakdown['percentage'];
            $profile->match_criteria = $breakdown['criteria'];
            return $profile;
        });
        $profiles = \App\Support\NikahScore::rank($profiles, Auth::id());
        $scoreGuide = \App\Support\NikahScore::guideFor($myProfile);

        // Manual pagination after sorting
        $page = $request->get('page', 1);
        $perPage = 9;
        $paginated = new \Illuminate\Pagination\LengthAwarePaginator(
            $profiles->forPage($page, $perPage),
            $profiles->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $sentInterestIds = $myProfile->sentInterests()->pluck('receiver_profile_id')->toArray();
        $savedProfileIds = $myProfile->savedProfiles()->pluck('saved_profile_id')->toArray();

        // Infinite scroll: the page's JS re-requests this same URL with
        // page=2, 3, ... and an AJAX header once the viewer nears the
        // bottom, and just wants the next batch of cards back, not a full
        // page reload.
        if ($request->ajax()) {
            return response()->json([
                'html' => view('nikah.partials.profile-cards', compact('paginated', 'sentInterestIds', 'savedProfileIds'))->render(),
                'has_more' => $paginated->hasMorePages(),
            ]);
        }

        $countries = CountryStates::countries();
        $countryStates = CountryStates::map();

        return view('nikah.browse', compact('paginated', 'sentInterestIds', 'savedProfileIds', 'myProfile', 'countries', 'countryStates', 'scoreGuide'));
    }

    public function toggleSave(NikahProfile $profile)
    {
        $myProfile = Auth::user()->nikahProfile;
        abort_unless($myProfile, 403);
        abort_if(\App\Models\NikahBlock::existsBetween($myProfile->id, $profile->id), 403);

        $existing = NikahSavedProfile::where('nikah_profile_id', $myProfile->id)
            ->where('saved_profile_id', $profile->id)
            ->first();

        if ($existing) {
            $existing->delete();
            return back()->with('status', 'Profile removed from saved.');
        }

        NikahSavedProfile::create([
            'nikah_profile_id' => $myProfile->id,
            'saved_profile_id' => $profile->id,
        ]);

        return back()->with('status', 'Profile saved!');
    }

    public function saved()
    {
        $myProfile = Auth::user()->nikahProfile;
        abort_unless($myProfile, 404);

        $saved = $myProfile->savedProfiles()->with('savedProfile.user')->get();
        $sentInterestIds = $myProfile->sentInterests()->pluck('receiver_profile_id')->toArray();

        return view('nikah.saved', compact('saved', 'sentInterestIds'));
    }

    public function view(NikahProfile $profile)
    {
        $myProfile = Auth::user()->nikahProfile;

        if ($blocked = $this->browsingBlockedRedirect($myProfile)) {
            return $blocked;
        }

        abort_if(\App\Models\NikahBlock::existsBetween($myProfile->id, $profile->id), 404, __('db.This profile is no longer available to you.'));

        // Check if there's a mutual accepted interest
        $hasAcceptedInterest = false;
        $interest = null;

        if ($myProfile) {
            $interest = \App\Models\NikahInterest::where(function ($q) use ($myProfile, $profile) {
                $q->where('sender_profile_id', $myProfile->id)
                    ->where('receiver_profile_id', $profile->id);
            })->orWhere(function ($q) use ($myProfile, $profile) {
                $q->where('receiver_profile_id', $myProfile->id)
                    ->where('sender_profile_id', $profile->id);
            })->first();

            $hasAcceptedInterest = $interest && $interest->status === 'accepted';
        }

        // Only show verified, active, non-suspended, public profiles — with
        // an exception for "active" when the two of you already have a
        // mutual accepted interest (see isViewableGivenAcceptedInterest()).
        abort_unless($profile->isViewableGivenAcceptedInterest($hasAcceptedInterest, $profile->sentPendingInterestTo($interest, $myProfile)), 404);

        $sentInterest = $myProfile
            ? \App\Models\NikahInterest::where('sender_profile_id', $myProfile->id)
            ->where('receiver_profile_id', $profile->id)
            ->first()
            : null;

        $isSaved = $myProfile
            ? \App\Models\NikahSavedProfile::where('nikah_profile_id', $myProfile->id)
            ->where('saved_profile_id', $profile->id)
            ->exists()
            : false;

        $matchBreakdown = $myProfile ? $profile->matchBreakdownWith($myProfile) : ['percentage' => 0, 'criteria' => []];
        $matchPercentage = $matchBreakdown['percentage'];
        $matchCriteria = $matchBreakdown['criteria'];

        return view('nikah.profile-view', compact(
            'profile',
            'hasAcceptedInterest',
            'interest',
            'sentInterest',
            'isSaved',
            'matchPercentage',
            'matchCriteria'
        ));
    }

    public function publicView(string $token)
    {
        $profile = NikahProfile::where('public_token', $token)->firstOrFail();

        // Possession of the (unguessable, 32-char random) token is the access
        // control here, so this deliberately ignores `visibility` — a Private
        // profile is hidden from search/browse but must still open via the
        // personal link its owner explicitly shared, otherwise "Private" is a
        // one-way trap with no way to ever be seen by anyone. Suspension and
        // is_active still hard-block though — those are real moderation/
        // owner actions that must hide the profile everywhere, unlike
        // verification_status (shown on-page as a Verified/Pending badge
        // instead of gating access) — a counselor sharing a just-created
        // client's card shouldn't 404 before an admin gets to review it.
        abort_unless($profile->is_active && !$profile->isSuspended(), 404);

        // Remember this page so that if a visitor registers or logs in from
        // here (e.g. to show interest), they land back on this exact profile
        // instead of the generic dashboard.
        if (!Auth::check()) {
            session(['url.intended' => url()->current()]);
        }

        // Shareable by link, but never indexed: members' age/city/marital status
        // must not show up in search engines.
        return response()
            ->view('nikah.public-profile', compact('profile'))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
