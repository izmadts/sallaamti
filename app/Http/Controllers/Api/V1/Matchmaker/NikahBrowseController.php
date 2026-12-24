<?php

namespace App\Http\Controllers\Api\V1\Matchmaker;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\NikahContactRequest;
use App\Models\NikahProfile;
use App\Support\ClientCandidatePool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// A matchmaker can browse every profile to help arrange matches, but never
// sees identity-revealing fields (CNIC, photo) — mirrors the web
// Matchmaker\NikahBrowseController's index/show/requestContact exactly,
// same NikahProfile::matchmakerVisible() scope, same redaction.
class NikahBrowseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // Owner, 24 Dec 2026: no free browse for a plain counselor — only
        // candidates for one of their own verified clients, matched to that
        // client's requirements (see App\Support\ClientCandidatePool).
        if (!ClientCandidatePool::bypasses()) {
            return $this->clientOnlyIndex($request);
        }

        // Only set when browsing on behalf of a specific client (the
        // Shortlist/Batches "pick a candidate" flow) — a plain browse has
        // no client to score candidates against or narrow by gender for.
        $lead = $request->filled('lead_id') ? Lead::with('requirement.items')->find($request->integer('lead_id')) : null;

        // requirement_type => requirement_value, keyed the same as
        // MatchmakingRequirementItem::TYPES — used below only as a fallback
        // for whichever of these the counselor hasn't explicitly filtered
        // by, so picking a candidate for a client starts already narrowed
        // to what's on file instead of a counselor having to re-type it.
        $requirementValues = $lead?->requirement?->items->pluck('requirement_value', 'requirement_type') ?? collect();
        $appliedFilters = [];

        $query = NikahProfile::with('user')->matchmakerVisible();

        // Owner (28 Nov 2026): find a profile directly by its Profile #.
        // An exact lookup ignores the client's saved preferences (they'd
        // otherwise hide the very profile being looked up); the
        // opposite-gender rule below still applies.
        if ($request->filled('profile_id')) {
            $profileId = (int) ltrim(trim((string) $request->profile_id), '#');
            $query->where('id', $profileId);
            $requirementValues = collect();
            $appliedFilters['profile_id'] = $profileId;
        }

        if ($lead?->gender) {
            // Owner, 15 Nov 2026: opposite-gender only when picking for a
            // specific client is a hard rule, not a default the counselor
            // can override — a male lead must never be able to shortlist a
            // male candidate, in either direction. Checked before (and
            // takes priority over) any client-supplied gender filter.
            $lockedGender = $lead->gender === 'male' ? 'female' : 'male';
            $query->whereHas('user', fn ($q) => $q->where('gender', $lockedGender));
            // Reported even though it's not a real "filter" the counselor
            // chose — the app uses this to show a locked indicator instead
            // of an editable Gender dropdown that the server would silently
            // overrule anyway.
            $appliedFilters['gender_locked'] = $lockedGender;
        } elseif ($request->filled('gender')) {
            $query->whereHas('user', fn ($q) => $q->where('gender', $request->gender));
        }

        $city = $request->filled('city') ? $request->city : $requirementValues->get('city');
        if ($city) {
            $query->where('city', 'like', '%' . $city . '%');
            $appliedFilters['city'] = $city;
        }

        $sect = $request->filled('sect') ? $request->sect : $requirementValues->get('sect');
        if ($sect) {
            $query->where('sect', 'like', '%' . $sect . '%');
            $appliedFilters['sect'] = $sect;
        }

        $maritalStatus = $request->filled('marital_status') ? $request->marital_status : $requirementValues->get('marital_status');
        if ($maritalStatus) {
            $query->where('marital_status', $maritalStatus);
            $appliedFilters['marital_status'] = $maritalStatus;
        }

        // "25-30" / "25 to 30" / a single "25+"-style minimum — same parsing
        // MatchmakingRequirementItem::ageMatches() uses, so a stored
        // age_range requirement narrows the list the same way it scores it.
        $minAge = $request->filled('min_age') ? $request->min_age : null;
        $maxAge = $request->filled('max_age') ? $request->max_age : null;
        if ($minAge === null && $maxAge === null && $requirementValues->get('age_range')) {
            preg_match_all('/\d+/', $requirementValues->get('age_range'), $matches);
            $numbers = array_map('intval', $matches[0] ?? []);
            if (count($numbers) === 1) {
                $minAge = $numbers[0];
            } elseif (count($numbers) >= 2) {
                [$minAge, $maxAge] = [min($numbers[0], $numbers[1]), max($numbers[0], $numbers[1])];
            }
        }
        if ($minAge !== null) {
            $query->where('age', '>=', $minAge);
            $appliedFilters['min_age'] = $minAge;
        }
        if ($maxAge !== null) {
            $query->where('age', '<=', $maxAge);
            $appliedFilters['max_age'] = $maxAge;
        }

        // Mirrors the web Matchmaker\NikahBrowseController's own education/
        // country/state filters — this API version only ever had
        // gender/city/sect/marital_status/age, so a counselor using the
        // mobile app had less to narrow by than the same role on the web
        // panel for no real reason.
        $education = $request->filled('education') ? $request->education : $requirementValues->get('education');
        if ($education) {
            $query->where('education', 'like', '%' . $education . '%');
            $appliedFilters['education'] = $education;
        }

        if ($request->filled('country')) {
            $query->where('country', $request->country);
            $appliedFilters['country'] = $request->country;
        }
        if ($request->filled('state')) {
            $query->where('state', 'like', '%' . $request->state . '%');
            $appliedFilters['state'] = $request->state;
        }

        $profiles = $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        return response()->json([
            'profiles' => collect($profiles->items())->map(fn ($p) => $this->cardPayload($p, lead: $lead)),
            'current_page' => $profiles->currentPage(),
            'last_page' => $profiles->lastPage(),
            'total' => $profiles->total(),
            // What the server actually filtered by, including anything
            // defaulted from the lead's own requirements rather than typed
            // by the counselor — so the picker's filter fields can show it
            // instead of looking empty while the list is already narrowed.
            // Cast to object: a plain browse with zero filters leaves this
            // array genuinely empty, which json_encode renders as a JSON
            // array (`[]`), not an object (`{}`) — the app's own code
            // expects a map/object and crashes decoding a List instead
            // (found 15 Nov 2026, live-device test: Browse tab went blank
            // on first open, before any filter was ever set).
            'applied_filters' => (object) $appliedFilters,
        ]);
    }

    // Same response shape as index() so every app build reads it; adds
    // `restricted` and `message` (an empty list carries the reason).
    private function clientOnlyIndex(Request $request): JsonResponse
    {
        $lead = $request->filled('lead_id')
            ? Lead::with(['requirement.items', 'nikahProfile'])
                ->where('assigned_to', auth()->id())
                ->find($request->integer('lead_id'))
            : null;

        $reason = $lead ? ClientCandidatePool::blockReason($lead) : 'no_client';
        $appliedFilters = [];
        if ($lead && ($gender = ClientCandidatePool::targetGender($lead))) {
            $appliedFilters['gender_locked'] = $gender;
        }

        $rows = collect();
        if (!$reason) {
            // Optional narrowing inside the matched pool; never widens it.
            $rows = ClientCandidatePool::ranked($lead, function ($query) use ($request, &$appliedFilters) {
                if ($request->filled('profile_id')) {
                    $profileId = (int) ltrim(trim((string) $request->profile_id), '#');
                    $query->where('id', $profileId);
                    $appliedFilters['profile_id'] = $profileId;
                }
                foreach (['city', 'sect', 'education', 'state'] as $field) {
                    if ($request->filled($field)) {
                        $query->where($field, 'like', '%' . $request->input($field) . '%');
                        $appliedFilters[$field] = $request->input($field);
                    }
                }
                if ($request->filled('marital_status')) {
                    $query->where('marital_status', $request->marital_status);
                    $appliedFilters['marital_status'] = $request->marital_status;
                }
                if ($request->filled('country')) {
                    $query->where('country', $request->country);
                    $appliedFilters['country'] = $request->country;
                }
                if ($request->filled('min_age')) {
                    $query->where('age', '>=', (int) $request->min_age);
                    $appliedFilters['min_age'] = (int) $request->min_age;
                }
                if ($request->filled('max_age')) {
                    $query->where('age', '<=', (int) $request->max_age);
                    $appliedFilters['max_age'] = (int) $request->max_age;
                }
            });
        }

        $perPage = 15;
        $lastPage = max(1, (int) ceil($rows->count() / $perPage));
        $page = min(max(1, $request->integer('page', 1)), $lastPage);
        $pageRows = $rows->slice(($page - 1) * $perPage, $perPage)->values();

        return response()->json([
            'profiles' => $pageRows->map(fn ($row) => $this->cardPayload($row['profile'], lead: $lead)),
            'current_page' => $page,
            'last_page' => $lastPage,
            'total' => $rows->count(),
            'applied_filters' => (object) $appliedFilters,
            'restricted' => true,
            'message' => ClientCandidatePool::blockMessage($reason)
                ?? ($rows->isEmpty() ? __('db.No profiles match this client\'s requirements yet.') : null),
        ]);
    }

    public function show(NikahProfile $profile): JsonResponse
    {
        abort_unless(ClientCandidatePool::visibleTo(auth()->user(), $profile), 404);

        $existingRequest = NikahContactRequest::where('nikah_profile_id', $profile->id)
            ->where('requested_by', auth()->id())
            ->latest()
            ->first();

        return response()->json([
            'profile' => $this->cardPayload($profile, detailed: true),
            'existing_request_status' => $existingRequest?->status,
        ]);
    }

    public function requestContact(Request $request, NikahProfile $profile): JsonResponse
    {
        abort_unless(ClientCandidatePool::visibleTo(auth()->user(), $profile), 404);

        $pending = NikahContactRequest::where('nikah_profile_id', $profile->id)
            ->where('requested_by', auth()->id())
            ->whereIn('status', ['pending', 'approved'])
            ->exists();

        if ($pending) {
            return response()->json(['message' => 'You already have a request on file for this profile.'], 409);
        }

        // Optional — a matchmaker can request contact while just browsing,
        // not only from a specific client's pick flow. Only trusted when it
        // actually belongs to this matchmaker, same ownership check
        // ClientController::authorizeClient() applies elsewhere, so one
        // counselor can't misattribute a request to another's client.
        $leadId = $request->filled('lead_id') && Lead::where('id', $request->integer('lead_id'))->where('assigned_to', auth()->id())->exists()
            ? $request->integer('lead_id')
            : null;

        NikahContactRequest::create([
            'nikah_profile_id' => $profile->id,
            'lead_id' => $leadId,
            'requested_by' => auth()->id(),
            'status' => 'pending',
        ]);

        return response()->json(['message' => __('db.Contact request sent to admin for review.')], 201);
    }

    private function cardPayload(NikahProfile $profile, bool $detailed = false, ?Lead $lead = null): array
    {
        $data = [
            'id' => $profile->id,
            'age' => $profile->age,
            'height' => $profile->height,
            'marital_status' => $profile->marital_status,
            'sect' => $profile->sect,
            'education' => $profile->education,
            'profession' => $profile->profession,
            'city' => $profile->city,
            'country' => $profile->country,
            'gender' => $profile->user?->gender,
            // matchmakerVisible() shows every opted-in profile regardless of
            // review state — a counselor could never tell a fully-verified
            // candidate from one that hasn't even finished paying the
            // verification fee. Mirrors the web member-facing trust badges
            // (NikahProfile::trustBadges(), resources/views/nikah/partials/
            // profile-card.blade.php) rather than inventing a separate scheme.
            'verification_status' => $profile->verification_status,
            'payment_status' => $profile->payment_status,
        ];

        if ($lead) {
            $data['match_score'] = $lead->matchScoreWith($profile);
        }

        if ($detailed) {
            $data['about'] = $profile->about;
            $data['expectations'] = $profile->expectations;
            $data['family_type'] = $profile->family_type;
            $data['ethnicity'] = $profile->ethnicity;
            $data['language'] = $profile->language;
            $data['prayer_frequency'] = $profile->prayer_frequency;
            $data['is_linked_to_lead'] = Lead::where('nikah_profile_id', $profile->id)->exists();
            // Same redacted (no CNIC/photo/contact-info) card the admin web
            // panel's "📋 Copy Summary" / WhatsApp buttons send
            // (admin/nikah/show.blade.php) — a matchmaker gets the identical
            // text, not a hand-rolled shorter one, on their own profile view.
            $data['share_summary'] = $profile->shareSummary();
        }

        return $data;
    }
}
