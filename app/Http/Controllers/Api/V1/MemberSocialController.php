<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MemberSocial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// App side of the public profile, follow, block, mute and privacy settings
// (levels plan, Phase 2).
class MemberSocialController extends Controller
{
    public function show(User $user, Request $request): JsonResponse
    {
        return response()->json(['profile' => MemberSocial::profile($user, $request->user(), \App\Services\MemberJourney::lang())]);
    }

    public function follow(User $user, Request $request): JsonResponse
    {
        $status = MemberSocial::follow($request->user(), $user);

        return response()->json(['follow_status' => $status, 'counts' => MemberSocial::counts($user)]);
    }

    public function unfollow(User $user, Request $request): JsonResponse
    {
        MemberSocial::unfollow($request->user(), $user);

        return response()->json(['follow_status' => 'none', 'counts' => MemberSocial::counts($user)]);
    }

    public function block(User $user, Request $request): JsonResponse
    {
        return response()->json(['is_blocked' => MemberSocial::toggle($request->user(), $user, 'block')]);
    }

    public function mute(User $user, Request $request): JsonResponse
    {
        return response()->json(['is_muted' => MemberSocial::toggle($request->user(), $user, 'mute')]);
    }

    /** followers | following of a member whose profile the viewer may see. */
    public function people(User $user, string $list, Request $request): JsonResponse
    {
        $viewer = $request->user();
        abort_unless(MemberSocial::canSeeProfile($viewer, $user), 403);
        [$mine, $other] = $list === 'followers' ? ['followed_id', 'follower_id'] : ['follower_id', 'followed_id'];

        $ids = DB::table('member_follows')->where($mine, $user->id)->where('status', 'accepted')->latest()->limit(200)->pluck($other);
        $people = User::whereIn('id', $ids)->where('is_active', true)->get()
            ->map(fn (User $u) => MemberSocial::card($u, $viewer))->values();

        return response()->json(['people' => $people]);
    }

    public function requests(Request $request): JsonResponse
    {
        $me = $request->user();
        $ids = DB::table('member_follows')->where('followed_id', $me->id)->where('status', 'pending')->latest()->pluck('follower_id');
        $people = User::whereIn('id', $ids)->get()->map(fn (User $u) => MemberSocial::card($u, $me))->values();

        return response()->json(['requests' => $people]);
    }

    public function answer(User $user, Request $request): JsonResponse
    {
        $request->validate(['accept' => ['required', 'boolean']]);
        MemberSocial::answerRequest($request->user(), $user, $request->boolean('accept'));

        return response()->json(['ok' => true, 'counts' => MemberSocial::counts($request->user())]);
    }

    public function privacy(Request $request): JsonResponse
    {
        return response()->json(['privacy' => MemberSocial::privacy($request->user())]);
    }

    public function updatePrivacy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'profile_visibility' => ['sometimes', Rule::in(MemberSocial::VISIBILITY)],
            'photo_visibility' => ['sometimes', Rule::in(MemberSocial::VISIBILITY)],
            'follow_policy' => ['sometimes', Rule::in(MemberSocial::FOLLOW_POLICY)],
            'show_achievements' => ['sometimes', 'boolean'],
            'show_donor_badges' => ['sometimes', 'boolean'],
            'share_milestones' => ['sometimes', 'boolean'],
            // The short "about me" on the public profile (same limit as the website).
            'public_bio' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]);
        if (array_key_exists('public_bio', $data)) {
            $data['public_bio'] = filled($data['public_bio']) ? trim($data['public_bio']) : null;
        }
        $request->user()->forceFill($data)->save();

        return response()->json(['privacy' => MemberSocial::privacy($request->user()->fresh())]);
    }
}
