<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NikahInterestReport;
use App\Models\NikahProfile;
use App\Support\NikahInterestReports;
use Illuminate\Http\Request;

/**
 * Owner, 1 Jan 2027: Nikah > Interest Reports. Members report an interest
 * from someone who doesn't meet their requirements. Senders with the most
 * reports in the last 30 days come first; 5 pause their interests for 7
 * days, and the admin can lift that early.
 */
class NikahInterestReportController extends Controller
{
    public function index(Request $request)
    {
        $since = now()->subDays(NikahInterestReports::WINDOW_DAYS);
        $blockedOnly = $request->query('show') === 'blocked';

        $counts = NikahInterestReport::where('created_at', '>=', $since)
            ->selectRaw('sender_profile_id, count(*) as reports, max(created_at) as last_at')
            ->groupBy('sender_profile_id')
            ->pluck('reports', 'sender_profile_id');

        $query = NikahProfile::with('user:id,name,email')
            ->where(function ($q) use ($counts) {
                $q->whereIn('id', $counts->keys())->orWhere('interest_blocked_until', '>', now());
            });
        if ($blockedOnly) {
            $query->where('interest_blocked_until', '>', now());
        }

        $senders = $query->get()
            ->sortByDesc(fn ($p) => [$p->interest_blocked_until?->isFuture() ? 1 : 0, $counts[$p->id] ?? 0])
            ->values();

        $recent = NikahInterestReport::with(['sender.user:id,name', 'reporter.user:id,name'])
            ->whereIn('sender_profile_id', $senders->pluck('id'))
            ->where('created_at', '>=', $since)
            ->latest()->get()->groupBy('sender_profile_id');

        return view('admin.nikah.interest-reports', [
            'senders' => $senders,
            'counts' => $counts,
            'recent' => $recent,
            'blockedOnly' => $blockedOnly,
        ]);
    }

    public function unblock(NikahProfile $profile)
    {
        NikahInterestReports::unblock($profile);

        return back()->with('status', 'Sending interest is open again for '.($profile->user?->name ?? 'profile #'.$profile->id).'.');
    }
}
