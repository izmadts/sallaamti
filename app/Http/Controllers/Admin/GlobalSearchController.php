<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * One search box for the whole admin (owner, 25 Dec 2026 audit G1): name, phone,
 * email, "#123" profile id or "L123" lead id. One match opens it directly.
 */
class GlobalSearchController extends Controller
{
    public function __invoke(Request $request)
    {
        $q = trim((string) $request->input('q'));
        if (mb_strlen($q) < 2) {
            return back()->with('error', 'Type at least 2 letters, a phone number or #ID.');
        }

        $digits = preg_replace('/\D+/', '', $q);
        $tail = strlen($digits) >= 7 ? substr($digits, -10) : null;

        // Direct ids: "#123" = Nikah profile, "L123" = lead
        if (preg_match('/^#(\d+)$/', $q, $m) && ($p = NikahProfile::find($m[1]))) {
            return redirect()->route('admin.nikah.show', $p);
        }
        if (preg_match('/^[Ll](\d+)$/', $q, $m) && ($l = Lead::find($m[1]))) {
            return redirect()->route('admin.leads.show', $l);
        }

        $users = User::query()
            ->where(function ($w) use ($q, $tail) {
                $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%");
                if ($tail) {
                    $w->orWhere('phone', 'like', "%{$tail}");
                }
            })
            ->with('nikahProfile:id,user_id,city,verification_status')
            ->limit(25)->get();

        $leads = Lead::query()
            ->with('assignedTo:id,name')
            ->where(function ($w) use ($q, $tail) {
                $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%");
                if ($tail) {
                    $w->orWhere('phone', 'like', "%{$tail}");
                }
            })
            ->latest()->limit(25)->get();

        if ($users->count() + $leads->count() === 1) {
            return $users->count()
                ? redirect()->route('admin.users.show', $users->first())
                : redirect()->route('admin.leads.show', $leads->first());
        }

        return view('admin.search', compact('q', 'users', 'leads'));
    }
}
