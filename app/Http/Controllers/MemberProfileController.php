<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\MemberSocial;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Website side of the public profile, follow, block, mute and privacy
// settings (levels plan, Phase 2).
class MemberProfileController extends Controller
{
    public function show(User $user, Request $request)
    {
        $p = MemberSocial::profile($user, $request->user(), 'ur', api: false);

        return view('members.show', ['p' => $p, 'member' => $user]);
    }

    public function follow(User $user, Request $request)
    {
        $status = MemberSocial::follow($request->user(), $user);

        return back()->with('status', $status === 'pending' ? 'فالو کی درخواست بھیج دی گئی۔' : 'آپ اب فالو کر رہے ہیں۔');
    }

    public function unfollow(User $user, Request $request)
    {
        MemberSocial::unfollow($request->user(), $user);

        return back();
    }

    public function block(User $user, Request $request)
    {
        $on = MemberSocial::toggle($request->user(), $user, 'block');

        return back()->with('status', $on ? 'بلاک کر دیا گیا۔' : 'بلاک ختم کر دیا گیا۔');
    }

    public function mute(User $user, Request $request)
    {
        $on = MemberSocial::toggle($request->user(), $user, 'mute');

        return back()->with('status', $on ? 'ان کی پوسٹس اب آپ کی وال پر نہیں آئیں گی۔' : 'میوٹ ختم کر دیا گیا۔');
    }

    public function answer(User $user, Request $request)
    {
        MemberSocial::answerRequest($request->user(), $user, $request->boolean('accept'));

        return back();
    }

    public function updatePrivacy(Request $request)
    {
        $data = $request->validate([
            'profile_visibility' => ['required', Rule::in(MemberSocial::VISIBILITY)],
            'photo_visibility' => ['required', Rule::in(MemberSocial::VISIBILITY)],
            'follow_policy' => ['required', Rule::in(MemberSocial::FOLLOW_POLICY)],
        ]);
        $data['show_achievements'] = $request->boolean('show_achievements');
        $data['show_donor_badges'] = $request->boolean('show_donor_badges');
        $data['share_milestones'] = $request->boolean('share_milestones');
        $request->user()->forceFill($data)->save();

        return back()->with('status', 'privacy-updated');
    }
}
