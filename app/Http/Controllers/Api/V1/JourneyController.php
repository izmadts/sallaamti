<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\MemberJourney;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// «سلامتی کا سفر» (owner, 2 Dec 2026): the member's own level, stars, days,
// modules and badges. Opening it also marks today's «حاضری».
class JourneyController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        MemberJourney::recordAttendance($request->user(), 'app');

        // The app's dashboard card asks for this on every app open: same
        // 5-minute cache as the web dashboard card (server load).
        return response()->json(['journey' => MemberJourney::cachedFor($request->user()) ?? MemberJourney::for($request->user())]);
    }

    // "Who invited you?": an app member types a friend's invite code in their
    // first week (a link opened in the app cannot carry it).
    public function referrer(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']]);
        $user = $request->user();
        abort_if($user->referred_by, 422, 'You have already added an invite code.');
        abort_if($user->created_at && $user->created_at->lt(now()->subDays(\App\Services\Referrals::APP_CODE_DAYS)), 422, 'An invite code can only be added in your first week.');
        abort_unless(\App\Services\Referrals::attach($user, $request->input('code')), 422, 'This invite code was not found.');

        return response()->json(['journey' => MemberJourney::for($user->fresh())]);
    }

    // Daily task "read today's verse or hadith": the app's "I've read it" button.
    public function markRead(Request $request): JsonResponse
    {
        \App\Services\DailyTasks::mark($request->user()->id, 'read');

        return response()->json(['journey' => MemberJourney::for($request->user())]);
    }

    public function attendance(Request $request): JsonResponse
    {
        MemberJourney::recordAttendance($request->user(), $request->input('source') === 'web' ? 'web' : 'app');

        return response()->json(['message' => 'ok']);
    }
}
