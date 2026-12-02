<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\V1\ChallengeController as ApiChallengeController;
use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Public web side of Trends & Challenges: /challenges and /c/{slug}. Members
// who are logged in on the website can join and tick here too (same tables as
// the app), so the challenge works tonight even before the app update.
class ChallengeController extends Controller
{
    public function index(): View
    {
        $challenges = Challenge::live()->orderBy('sort_order')->orderByDesc('starts_on')->get();

        return view('challenges.index', compact('challenges'));
    }

    public function show(Request $request, Challenge $challenge): View
    {
        abort_unless($challenge->is_published, 404);
        Challenge::$forceUrdu = true; // the challenge page is an Urdu page
        $participant = $challenge->participantFor($request->user());
        if (! $request->user()) {
            // After login/register, come back here (join is a POST, so it can't be the intended URL).
            $request->session()->put('url.intended', route('challenges.show', $challenge));
        }

        return view('challenges.show', [
            'challenge' => $challenge,
            'participant' => $participant,
            'counters' => $challenge->counters(),
            'now' => Challenge::now(),
        ]);
    }

    public function join(Request $request, Challenge $challenge): RedirectResponse
    {
        abort_unless($challenge->is_published && ! $challenge->hasEnded(), 404);
        ChallengeParticipant::firstOrCreate(
            ['challenge_id' => $challenge->id, 'user_id' => $request->user()->id],
            ['joined_at' => now(), 'source' => 'web'],
        );
        $challenge->forgetCounters();

        return redirect()->route('challenges.show', $challenge)->with('success', 'آپ شامل ہو گئے۔ اللہ قبول فرمائے۔');
    }

    public function checkin(Request $request, Challenge $challenge): RedirectResponse
    {
        abort_unless($challenge->is_published, 404);
        $participant = $challenge->participantFor($request->user());
        if (! $participant) {
            return redirect()->route('challenges.show', $challenge)->with('error', 'پہلے چیلنج میں شامل ہوں۔');
        }
        [$ok, $reason] = $participant->checkIn(source: 'web');
        Challenge::$forceUrdu = true; // the challenge page is an Urdu page

        return redirect()->route('challenges.show', $challenge)
            ->with($ok ? 'success' : 'error', ApiChallengeController::reasonMessage($reason, $challenge));
    }
}
