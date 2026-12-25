<?php

namespace App\Http\Controllers\Matchmaker;

use App\Http\Controllers\Api\V1\Matchmaker\ClientController as ApiClientController;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadShortlistItem;
use Illuminate\Http\Request;

/**
 * Website versions of NC app actions (owner, 25 Dec 2026: "counselors mostly use
 * the app, but those without it use the website, and it must work like the app";
 * audit M1). Each one runs the very same app (API) code, so the rules stay one,
 * and turns the JSON answer into a normal page redirect with a message.
 */
class AppParityController extends Controller
{
    public function finalizeShortlist(Request $request, Lead $lead, LeadShortlistItem $item)
    {
        app(ApiClientController::class)->finalizeShortlistItem($request, $lead, $item);

        return redirect()->route('matchmaker.clients.show', $lead)->with('status', __('db.Candidate finalized — moved to Proposals.'));
    }

    public function packagePayment(Request $request, Lead $lead)
    {
        app(ApiClientController::class)->submitPackagePayment($request, $lead);

        return redirect()->route('matchmaker.clients.show', $lead)->with('status', __('db.Package payment sent. Admin will confirm it.'));
    }

    /** The counselor's notifications on the website (the app has a list; the website had none). */
    public function notifications(Request $request)
    {
        $notifications = $request->user()->notifications()->latest()->paginate(30);
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return view('matchmaker.notifications', compact('notifications'));
    }
}
