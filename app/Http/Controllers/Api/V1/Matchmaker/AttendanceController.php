<?php

namespace App\Http\Controllers\Api\V1\Matchmaker;

use App\Http\Controllers\Controller;
use App\Models\NcActivityEvent;
use App\Models\NcWorkProfile;
use App\Support\NcDaySummary;
use App\Support\NcPresence;
use App\Support\NcWork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

// Owner, 28 Dec 2026 (developer note, Hissa 1): Online / Break / Offline,
// the app's activity upload, and today's figures. New endpoints only, so
// older NC app builds are not affected.
class AttendanceController extends Controller
{
    public function presence(Request $request): JsonResponse
    {
        return response()->json(NcPresence::payload($request->user()) + ['today' => NcDaySummary::live($request->user())]);
    }

    public function updatePresence(Request $request): JsonResponse
    {
        $data = $request->validate([
            'state' => ['required', 'in:online,break,offline'],
            'reason' => ['nullable', 'string', 'max:20'],
            'consent' => ['nullable', 'boolean'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        // Owner, 1 Jan 2027: today's report first (NC app build 36+).
        if ($data['state'] === 'offline' && \App\Support\NcDailyReports::missingBeforeOffline($request->user(), $request)) {
            return response()->json([
                'code' => 'daily_report_required',
                'message' => __('db.Please send today\'s report before going Offline.'),
                'report' => \App\Support\NcDailyReports::payload($request->user()),
            ], 409);
        }

        NcPresence::change($request->user(), $data['state'], $data);

        $message = match ($data['state']) {
            'online' => __('db.You are Online. Have a good day of work!'),
            'break' => __('db.You are on a break.'),
            default => __('db.You are Offline.'),
        };

        return response()->json(['message' => $message] + NcPresence::payload($request->user()));
    }

    // The app keeps its events and sends them every 15 minutes or when going
    // Offline (max 200 a time). Types the server records itself are ignored.
    public function batch(Request $request): JsonResponse
    {
        $data = $request->validate([
            'events' => ['required', 'array', 'max:200'],
            'events.*.type' => ['required', 'string', 'max:24'],
            'events.*.lead_id' => ['nullable', 'integer'],
            'events.*.happened_at' => ['required', 'date'],
            'events.*.meta' => ['nullable', 'array'],
        ]);
        $user = $request->user();
        $oldest = now()->subDays(max(1, NcWork::int('nc_activity_retention_days')));
        $latest = now()->addMinutes(5);
        $rows = [];
        $skipped = 0;
        $lastUse = null;

        foreach ($data['events'] as $e) {
            $at = rescue(fn () => Carbon::parse($e['happened_at'])->setTimezone(config('app.timezone')), null, false);
            if (! in_array($e['type'], NcActivityEvent::CLIENT_TYPES, true) || ! $at || $at->lt($oldest) || $at->gt($latest)) {
                $skipped++;

                continue;
            }
            $at = $at->gt(now()) ? now() : $at;
            $meta = array_slice((array) ($e['meta'] ?? []), 0, 5, true);
            $rows[] = [
                'user_id' => $user->id,
                'type' => $e['type'],
                'lead_id' => $e['lead_id'] ?? null,
                'meta' => $meta ? json_encode($meta) : null,
                'happened_at' => $at,
                'created_at' => now(),
            ];
            if ($e['type'] !== 'app_background' && (! $lastUse || $at->gt($lastUse))) {
                $lastUse = $at;
            }
        }
        if ($rows) {
            NcActivityEvent::insert($rows);
        }

        // The latest moment the NC really used the app counts as interaction.
        $p = NcWorkProfile::where('user_id', $user->id)->first();
        if ($lastUse && $p && $p->presence !== 'offline' && (! $p->last_interaction_at || $lastUse->gt($p->last_interaction_at))) {
            $p->forceFill(['last_interaction_at' => $lastUse, 'inactivity_reminded_at' => null, 'on_call_since' => null])->save();
        }

        return response()->json(['saved' => count($rows), 'skipped' => $skipped]);
    }

    // The NC dashboard for a period (owner, 29 Dec 2026): ?range=today|yesterday|
    // this_week|last_week|last_7|last_28|this_month|last_month|custom(&from=&to=).
    public function overview(Request $request): JsonResponse
    {
        $range = \App\Support\NcStats::range($request->input('range'), $request->input('from'), $request->input('to'));

        return response()->json(\App\Support\NcStats::overview($request->user(), $range));
    }

    // Owner, 1 Jan 2027: the end-of-day report (figures filled by the app + one line).
    public function dailyReport(Request $request): JsonResponse
    {
        return response()->json(\App\Support\NcDailyReports::payload($request->user()));
    }

    public function submitDailyReport(Request $request): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:1000']], [
            'note.required' => __('db.Write one line about your day.'),
            'note.min' => __('db.Write one line about your day.'),
        ]);
        \App\Support\NcDailyReports::submit($request->user(), $data['note']);

        return response()->json(['message' => __('db.Report sent. Thank you for today\'s work!')] + \App\Support\NcDailyReports::payload($request->user()));
    }

    public function today(Request $request): JsonResponse
    {
        return response()->json(['today' => NcDaySummary::live($request->user())]);
    }
}
