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

    public function attendance(Request $request): JsonResponse
    {
        MemberJourney::recordAttendance($request->user(), $request->input('source') === 'web' ? 'web' : 'app');

        return response()->json(['message' => 'ok']);
    }
}
