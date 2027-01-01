<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\NikahBlock;
use App\Models\NikahInterest;
use App\Models\NikahProfile;
use App\Models\NikahProfileView;
use App\Models\NikahSavedProfile;
use App\Support\NikahScore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class NikahBrowseController extends Controller
{
    // Same three gates as the web's browsingBlockedRedirect(), translated
    // to a JSON error code the app branches on (redirects don't mean
    // anything to an API client) instead of a redirect response.
    private function browsingBlockedResponse(?NikahProfile $myProfile): ?JsonResponse
    {
        if (! $myProfile) {
            return response()->json(['code' => 'no_profile', 'message' => __('db.Create your Nikah profile first to explore matches.')], 409);
        }
        if ($myProfile->payment_status !== 'confirmed') {
            $fee = $myProfile->applicableVerificationFee();

            return response()->json(['code' => 'payment_required', 'message' => __("db.A small step that protects everyone\n\nWe're Pakistan's first Islamic matrimonial platform — built so families can trust every profile they see. The one-time Rs. :amount verification fee keeps this space free of fake entries and casual browsing, reserved only for those truly serious about Nikah.", ['amount' => number_format($fee)])], 402);
        }
        if ($myProfile->verification_status !== 'verified') {
            return response()->json(['code' => 'pending_verification', 'message' => __('db.Your profile is still awaiting verification by our team.')], 403);
        }

        return null;
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->gender) {
            return response()->json(['code' => 'gender_required', 'message' => __('db.Please select your gender on your profile first.')], 409);
        }

        $myProfile = $user->nikahProfile;

        // The list itself is always a teaser — whether there's no profile
        // yet, or a profile that exists but is still unpaid/unverified.
        // Viewing a specific profile's full detail, saving, or sending
        // interest still require full eligibility — see
        // show()/savedProfiles() (still gated) and NikahInterestController
        // (gated via canInteract()).

        // Both directions of a block — not just profiles I blocked, but
        // also whoever blocked me, so their card doesn't dead-end into a
        // 404 the moment it's tapped. See NikahBlock::excludedProfileIds().
        $blockedIds = $myProfile ? NikahBlock::excludedProfileIds($myProfile->id) : [];

        // 27 Dec 2026: scoring 1,000 profiles on every page request made this the
        // busiest slow API call. The ranked order (id, match %, score) is now kept
        // for a few minutes per viewer + filters + blocks + own profile version;
        // only the 9 cards of the page are loaded fresh, so hidden/suspended
        // profiles, interests and saves still show their current state.
        $ranked = $this->rankedList($request, $user, $myProfile, $blockedIds);

        $page = max(1, (int) $request->input('page', 1));
        $perPage = 9;
        $total = count($ranked);
        $pageRows = array_slice($ranked, ($page - 1) * $perPage, $perPage);

        $pageItems = collect();
        if ($pageRows) {
            $loaded = NikahProfile::memberSearchable()
                ->whereIn('id', array_column($pageRows, 'id'))
                ->whereNotIn('id', $blockedIds)
                ->with(['user', 'photos' => fn ($q) => $q->where('is_primary', true)])
                ->get()->keyBy('id');
            $progress = NikahScore::quranProgress($loaded->pluck('user_id')->filter()->unique()->values()->all());

            foreach ($pageRows as $row) {
                $p = $loaded->get($row['id']);
                if (! $p) {
                    continue;
                }
                if ($myProfile) {
                    $p->match_percentage = $row['match'];
                }
                $q = $progress[$p->user_id] ?? ['done' => [], 'progress' => []];
                $p->quran_courses_done = $q['done'];
                $p->quran_courses_progress = $q['progress'];
                $p->sallaamti_score = $row['score'];
                $pageItems->push($p);
            }
        }

        $sentInterestIds = $myProfile ? $myProfile->sentInterests()->pluck('receiver_profile_id')->toArray() : [];
        $savedProfileIds = $myProfile ? $myProfile->savedProfiles()->pluck('saved_profile_id')->toArray() : [];

        return response()->json([
            'profiles' => $pageItems->map(fn ($p) => $this->cardPayload($p, $sentInterestIds, $savedProfileIds)),
            'current_page' => $page,
            'has_more' => ($page * $perPage) < $total,
            'total' => $total,
            // New in Dec 2026 (extra key; older builds ignore it): the viewer's
            // own score and how to raise it, shown above the list from build
            // SCORE_FROM_BUILD on.
            'my_score' => $myProfile ? NikahScore::guideFor($myProfile) : null,
        ]);
    }

    public const RANK_CACHE_SECONDS = 300;

    public const RANK_FILTERS = ['city', 'sect', 'education', 'ethnicity', 'language', 'family_type', 'state', 'country', 'min_age', 'max_age', 'marital_status', 'prayer_frequency', 'open_to_polygamy'];

    public static function rankCacheKey(Request $request, User $user, ?NikahProfile $myProfile, array $blockedIds): string
    {
        sort($blockedIds);
        $filters = [];
        foreach (self::RANK_FILTERS as $f) {
            if ($request->filled($f)) {
                $filters[$f] = (string) $request->input($f);
            }
        }

        return 'nikah-browse-rank:'.$user->id.':'.md5(json_encode([
            $user->gender,
            // Own profile fields drive the match %; the activity touch
            // (TrackNikahActivity, every 5 min) must not empty the cache.
            $myProfile ? Arr::except($myProfile->getAttributes(), ['last_active_at', 'updated_at']) : null,
            $filters,
            $blockedIds,
        ]));
    }

    /** @return array<int, array{id:int, match:int|float, score:float}> best first */
    private function rankedList(Request $request, User $user, ?NikahProfile $myProfile, array $blockedIds): array
    {
        $build = fn () => $this->buildRankedList($request, $user, $myProfile, $blockedIds);

        // A cache problem (e.g. table missing, value too big) must never break Browse.
        return rescue(
            fn () => Cache::remember(self::rankCacheKey($request, $user, $myProfile, $blockedIds), self::RANK_CACHE_SECONDS, $build),
            $build,
            false,
        );
    }

    private function buildRankedList(Request $request, User $user, ?NikahProfile $myProfile, array $blockedIds): array
    {
        $query = NikahProfile::memberSearchable()
            ->where('user_id', '!=', $user->id)
            ->whereNotIn('id', $blockedIds)
            ->whereHas('user', fn ($q) => $q->where('gender', '!=', $user->gender))
            ->with(['user', 'photos' => fn ($q) => $q->where('is_primary', true)]);

        foreach (['city', 'sect', 'education', 'ethnicity', 'language', 'family_type'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, 'like', '%'.$request->$field.'%');
            }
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
        if ($request->filled('marital_status')) {
            $query->where('marital_status', $request->marital_status);
        }
        if ($request->filled('prayer_frequency')) {
            $query->where('prayer_frequency', $request->prayer_frequency);
        }
        if ($request->boolean('open_to_polygamy')) {
            $query->where('open_to_polygamy', true);
        }

        // 25 Dec 2026: 1,000 most recently active (was the 300 newest), ordered
        // by the Sallaamti Score — see App\Support\NikahScore.
        $profiles = $query->orderByDesc('last_active_at')->orderByDesc('created_at')->limit(1000)->get();

        // Owner, 1 Jan 2027: only profiles whose requirements the viewer meets
        // (marital status / age / minimum education; "Any" or empty = anyone).
        if ($myProfile) {
            $profiles = $profiles->filter(fn ($p) => \App\Support\NikahRequirements::meets($myProfile, $p))->values();
        }

        // No profile yet means nothing to compare preferences against —
        // every card is an equal teaser rather than a 0% match (which would
        // read as "none of these suit you" instead of "create a profile to
        // see compatibility"); the rest of the score still orders them.
        if ($myProfile) {
            $profiles = $profiles->map(function ($profile) use ($myProfile) {
                $profile->match_percentage = $profile->matchBreakdownWith($myProfile)['percentage'];

                return $profile;
            });
        }
        return NikahScore::rank($profiles, $user->id)
            ->map(fn ($p) => ['id' => $p->id, 'match' => $p->match_percentage ?? 0, 'score' => $p->sallaamti_score])
            ->all();
    }

    // The member's own Sallaamti Score and next steps (for the app's Score screen).
    public function myScore(Request $request): JsonResponse
    {
        $myProfile = $request->user()->nikahProfile;
        if (! $myProfile) {
            return response()->json(['code' => 'no_profile', 'message' => __('db.Create your Nikah profile first to explore matches.')], 409);
        }

        return response()->json(NikahScore::guideFor($myProfile));
    }

    public function show(Request $request, NikahProfile $profile): JsonResponse
    {
        $user = $request->user();
        $myProfile = $user->nikahProfile;

        if ($blocked = $this->browsingBlockedResponse($myProfile)) {
            return $blocked;
        }

        abort_if(NikahBlock::existsBetween($myProfile->id, $profile->id), 404, __('db.This profile is no longer available to you.'));

        $interest = NikahInterest::where(function ($q) use ($myProfile, $profile) {
            $q->where('sender_profile_id', $myProfile->id)->where('receiver_profile_id', $profile->id);
        })->orWhere(function ($q) use ($myProfile, $profile) {
            $q->where('receiver_profile_id', $myProfile->id)->where('sender_profile_id', $profile->id);
        })->first();

        $hasAcceptedInterest = $interest && $interest->status === 'accepted';

        // "Hidden from search" shouldn't 404 a profile you already have a
        // mutual accepted interest with — see isViewableGivenAcceptedInterest().
        // A pending interest this profile sent me also opens it (see the model).
        abort_unless(
            $profile->isViewableGivenAcceptedInterest($hasAcceptedInterest, $profile->sentPendingInterestTo($interest, $myProfile)),
            404,
            __('db.This profile is no longer available to you.')
        );

        NikahProfileView::record($myProfile->id, $profile->id);

        $breakdown = $profile->matchBreakdownWith($myProfile);

        $isSaved = NikahSavedProfile::where('nikah_profile_id', $myProfile->id)->where('saved_profile_id', $profile->id)->exists();

        // Owner, 1 Jan 2027: reached by a direct link, the profile still opens,
        // but the app shows "you don't meet this profile's requirements"
        // instead of the Send interest button (new builds only; older builds
        // are stopped by send()'s 409).
        $extra = [];
        if (\App\Support\NikahRequirements::newBuild($request)) {
            $failed = \App\Support\NikahRequirements::blockingFor($myProfile, $profile);
            $extra = [
                'can_send_interest' => $failed === [],
                'requirements_failed' => $failed,
                'requirements_failed_labels' => \App\Support\NikahRequirements::labels($failed),
            ];
        }

        return response()->json($extra + [
            'profile' => $this->cardPayload($profile, [], [], detailed: true),
            'match_percentage' => $breakdown['percentage'],
            'match_criteria' => $breakdown['criteria'],
            'interest_status' => $interest?->status,
            'is_mine_sent' => $interest && (int) $interest->sender_profile_id === (int) $myProfile->id,
            'is_saved' => $isSaved,
            // Guardian contact only reveals after mutual acceptance — same
            // gate resources/views/nikah/profile-view.blade.php uses.
            'interest_id' => $interest?->id,
            'has_accepted_interest' => $hasAcceptedInterest,
            // 14 Dec 2026: copy/share this profile (WhatsApp etc.). Text only,
            // no name, photo or contact, and no personal link (see shareSummary()).
            'share_text' => $profile->shareSummary(withPublicLink: false),
            'contact' => $hasAcceptedInterest ? [
                'guardian_name' => $profile->guardian_name,
                'guardian_relation' => $profile->guardian_relation,
                'guardian_contact' => $profile->guardian_contact,
            ] : null,
        ]);
    }

    // The web equivalent (NikahProfileController::saved()) — a member's own
    // saved/shortlisted candidates, same card shape as the main browse list.
    public function savedProfiles(Request $request): JsonResponse
    {
        $user = $request->user();
        $myProfile = $user->nikahProfile;

        if ($blocked = $this->browsingBlockedResponse($myProfile)) {
            return $blocked;
        }

        $savedIds = $myProfile->savedProfiles()->pluck('saved_profile_id')->toArray();
        $sentInterestIds = $myProfile->sentInterests()->pluck('receiver_profile_id')->toArray();

        $profiles = NikahProfile::memberSearchable()
            ->whereIn('id', $savedIds)
            ->with(['user', 'photos' => fn ($q) => $q->where('is_primary', true)])
            ->get()
            ->map(function ($profile) use ($myProfile) {
                $profile->match_percentage = $profile->matchBreakdownWith($myProfile)['percentage'];

                return $profile;
            });

        return response()->json([
            'profiles' => $profiles->map(fn ($p) => $this->cardPayload($p, $sentInterestIds, $savedIds)),
        ]);
    }

    // Deliberately NOT behind browsingBlockedResponse() — a pending/unpaid
    // member reading who's viewed their own profile is reading their own
    // incoming data, unrelated to their own eligibility to go browse
    // others. Someone verified could still have viewed a pending profile
    // before it was taken down from search, so this can be non-empty even
    // for a member who could never see this list's entries the other way
    // around.
    public function whoViewedMe(Request $request): JsonResponse
    {
        $myProfile = $request->user()->nikahProfile;
        abort_unless($myProfile, 404, __('db.Create your Nikah profile first.'));

        $views = NikahProfileView::where('viewed_profile_id', $myProfile->id)
            ->orderByDesc('last_viewed_at')
            ->with('viewer.user')
            ->get();

        $sentInterestIds = $myProfile->sentInterests()->pluck('receiver_profile_id')->toArray();
        $savedIds = $myProfile->savedProfiles()->pluck('saved_profile_id')->toArray();

        return response()->json([
            'views' => $views->map(function (NikahProfileView $view) use ($sentInterestIds, $savedIds) {
                $card = $this->cardPayload($view->viewer, $sentInterestIds, $savedIds);
                $card['view_count'] = $view->view_count;
                $card['last_viewed_at'] = $view->last_viewed_at?->toIso8601String();

                return $card;
            }),
        ]);
    }

    public function toggleSave(Request $request, NikahProfile $profile): JsonResponse
    {
        $myProfile = $request->user()->nikahProfile;
        abort_unless($myProfile, 403);
        abort_if(NikahBlock::existsBetween($myProfile->id, $profile->id), 403);

        $existing = NikahSavedProfile::where('nikah_profile_id', $myProfile->id)->where('saved_profile_id', $profile->id)->first();

        if ($existing) {
            $existing->delete();

            return response()->json(['saved' => false]);
        }

        NikahSavedProfile::create(['nikah_profile_id' => $myProfile->id, 'saved_profile_id' => $profile->id]);

        return response()->json(['saved' => true]);
    }

    // Public so Api\V1\NikahMatchmakingController can reuse the exact same
    // card shape for a proposal's candidate (same pattern already used
    // elsewhere — e.g. Matchmaker\ClientProfileController calling
    // NikahProfileController::profilePayload() via app(...)) instead of a
    // second, drifting copy of this shaping logic.
    public function cardPayload(NikahProfile $profile, array $sentInterestIds, array $savedProfileIds, bool $detailed = false): array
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
            'about' => $profile->about,
            'ethnicity' => $profile->ethnicity,
            'gender' => $profile->user?->gender,
            'trust_badges' => $profile->trustBadges(),
            'match_percentage' => $profile->match_percentage ?? 0,
            'has_sent_interest' => in_array($profile->id, $sentInterestIds),
            'is_saved' => in_array($profile->id, $savedProfileIds),
            'photo_url' => $profile->photo ? route('api.v1.nikah.file', [$profile, 'photo']) : null,
            'created_at' => $profile->created_at?->toIso8601String(),
            'last_active_at' => $profile->last_active_at?->toIso8601String(),
            // Dec 2026, extra keys (older builds ignore them): why this card is high.
            'sallaamti_score' => $profile->sallaamti_score ?? null,
            'quran_courses_done' => $profile->quran_courses_done ?? [],
            'quran_courses_progress' => $profile->quran_courses_progress ?? [],
        ];

        if ($detailed) {
            $data['expectations'] = $profile->expectations;
            $data['family_type'] = $profile->family_type;
            $data['ethnicity'] = $profile->ethnicity;
            $data['language'] = $profile->language;
            $data['prayer_frequency'] = $profile->prayer_frequency;
            $data['hijab_or_beard'] = $profile->hijab_or_beard;
            $data['diet'] = $profile->diet;
            // The whole profile, so a member who received an interest can decide
            // without asking (14 Dec 2026). Still no name, CNIC or guardian contact.
            $data['smokes'] = $profile->smokes;
            $data['caste'] = $profile->caste;
            $data['has_children'] = $profile->has_children;
            $data['children_count'] = $profile->children_count;
            $data['living_situation'] = $profile->living_situation;
            $data['state'] = $profile->state;
        }

        return $data;
    }
}
