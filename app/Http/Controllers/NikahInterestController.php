<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SendsNikahInterest;
use App\Models\NikahInterest;
use App\Models\NikahProfile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

class NikahInterestController extends Controller
{
    use SendsNikahInterest;

    /** Blocks mass-sending interest requests (spam/harassment) across the browse grid. */
    private function guardAgainstBruteForce(string $key): void
    {
        abort_if(
            RateLimiter::tooManyAttempts($key, 20),
            429,
            'Too many interest requests sent. Please wait before sending more.'
        );
        RateLimiter::hit($key, 3600);
    }

    public function send(NikahProfile $profile)
    {
        $myProfile = Auth::user()->nikahProfile;

        if (!$myProfile) {
            return redirect()->route('nikah.create');
        }

        $this->guardAgainstBruteForce('nikah-interest-send:' . Auth::id());

        // Owner, 1 Jan 2027: requirements, daily limit, pause (App\Support\NikahInterestGate).
        if ($myProfile->canInteract() && ($stop = \App\Support\NikahInterestGate::check($myProfile, $profile))) {
            return back()->with('error', $stop['message']);
        }

        $result = $this->sendInterestBetweenProfiles($myProfile, $profile);

        return match ($result['error']) {
            'not_eligible' => back()->with('error', 'Your profile must be fully verified and paid before you can send interest to others.'),
            'blocked' => abort(403),
            'previously_declined' => back()->with('status', 'This person already declined your interest — you can\'t resend it.'),
            default => back()->with('status', 'Interest sent! You will be notified if accepted.'),
        };
    }

    // Owner, 1 Jan 2027: "requirements not met" (App\Support\NikahInterestReports).
    public function report(NikahInterest $interest)
    {
        $myProfile = Auth::user()->nikahProfile;
        abort_unless($myProfile && (int) $interest->receiver_profile_id === (int) $myProfile->id, 403);
        $result = \App\Support\NikahInterestReports::report($interest, $myProfile, request('note'));

        return back()->with('status', $result['already'] ? __('db.You have already reported this interest.') : __('db.Reported. The interest is declined and our team will look at it.'));
    }

    public function index()
    {
        $myProfile = Auth::user()->nikahProfile;

        // QA finding: this is reachable from the dashboard's generic
        // Notifications card (covers every module's unread notifications,
        // not just Nikah interests) — a member with no Nikah profile yet
        // clicking it crashed on receivedInterests() on null. Every sibling
        // method here already guards this; this one didn't.
        if (!$myProfile) {
            return redirect()->route('nikah.create')->with('status', 'Create your Nikah profile to send and receive interests.');
        }

        $received = $myProfile->receivedInterests()->with('sender.user')->latest()->get();
        $sent = $myProfile->sentInterests()->with('receiver.user')->latest()->get();

        return view('nikah.interests', compact('received', 'sent'));
    }

    public function accept(NikahInterest $interest)
    {
        $myProfile = Auth::user()->nikahProfile;
        abort_unless($myProfile && (int) $interest->receiver_profile_id === (int) $myProfile->id, 403);

        if (!$myProfile->canInteract()) {
            return back()->with('error', 'Your profile must be fully verified and paid before you can accept interests.');
        }

        $this->acceptNikahInterest($interest);

        return back()->with('status', 'Interest accepted! Contact details are now visible to both sides.');
    }

    public function decline(NikahInterest $interest)
    {
        $myProfile = Auth::user()->nikahProfile;
        abort_unless($myProfile && (int) $interest->receiver_profile_id === (int) $myProfile->id, 403);

        $this->declineNikahInterest($interest);

        return back()->with('status', 'Interest declined.');
    }

    // Only the sender, and only before the other side has acted on it —
    // once accepted/declined, that's a real decision already made and
    // notified, not something to quietly undo. Deleting (not soft-
    // cancelling) the row lets the sender send interest to this profile
    // again later, same as if they'd never sent it.
    public function cancel(NikahInterest $interest)
    {
        $myProfile = Auth::user()->nikahProfile;
        abort_unless($myProfile && (int) $interest->sender_profile_id === (int) $myProfile->id, 403);

        if ($interest->status !== 'pending') {
            return back()->with('error', 'This interest has already been responded to and can\'t be cancelled.');
        }

        $interest->delete();

        return back()->with('status', 'Interest request cancelled.');
    }
}
