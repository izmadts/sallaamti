<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Badges;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// Admin > Badges: give a member a badge from the Sallaamti administration
// (levels plan). Who, which badge, why, and on what date.
class MemberBadgeController extends Controller
{
    public function index()
    {
        $badges = DB::table('member_badges')->join('users', 'users.id', '=', 'member_badges.user_id')
            ->leftJoin('users as giver', 'giver.id', '=', 'member_badges.awarded_by')
            ->orderByDesc('member_badges.awarded_on')->orderByDesc('member_badges.id')
            ->select('member_badges.*', 'users.name as member_name', 'users.email as member_email', 'giver.name as giver_name')
            ->paginate(30);

        return view('admin.badges.index', ['badges' => $badges]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'member' => ['required', 'string', 'max:255'],
            'badge' => ['required', Rule::in(array_merge(array_keys(Badges::ADMIN), ['custom']))],
            'title_ur' => ['required_if:badge,custom', 'nullable', 'string', 'max:80'],
            'title_en' => ['required_if:badge,custom', 'nullable', 'string', 'max:80'],
            'reason' => ['required', 'string', 'max:500'],
            'awarded_on' => ['required', 'date'],
        ]);
        $member = User::where('email', $data['member'])->orWhere('id', ctype_digit($data['member']) ? (int) $data['member'] : 0)->first();
        if (! $member) {
            return back()->withInput()->withErrors(['member' => 'No member found with that email or ID.']);
        }
        [$ur, $en] = $data['badge'] === 'custom' ? [$data['title_ur'], $data['title_en']] : Badges::ADMIN[$data['badge']];
        Badges::award($member, $data['badge'], $ur, $en, $data['reason'], $data['awarded_on'], $request->user());

        return back()->with('status', "Badge «{$en}» given to {$member->name}. They have been notified.");
    }

    public function destroy(int $badge)
    {
        DB::table('member_badges')->where('id', $badge)->where('kind', 'admin')->delete();

        return back()->with('status', 'Badge removed.');
    }
}
