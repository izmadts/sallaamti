<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\MatchmakingTimelineEvent;
use App\Models\NcActivityEvent;
use App\Models\NcDailySummary;
use App\Models\NcWorkProfile;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

// Owner, 28 Dec 2026 (developer note, section 4): one summary per Nikah
// Counselor per day, from what was recorded. Presence time from
// nc_activity_events; calls, WhatsApp and touched leads from the lead
// timeline (whoever was logged in); leads given and status changes from
// leads.assigned_at / leads.status_changed_at.
//
// Attendance (numbers in Settings):
//  full   = was Online, at least nc_full_minutes active (calls included),
//           at least nc_full_min_leads leads touched, and the day report
//           sent (only once nc_report_required is on, Hissa 2);
//  half   = at least nc_half_minutes active, but not full;
//  absent = never Online, or under nc_half_minutes.
// Office NC Online later than shift start + nc_late_grace_minutes = late.
// An admin's change (with a reason) sits in attendance_override.
class NcDaySummary
{
    private const PRESENCE_AFTER = [
        'online' => 'online', 'break_end' => 'online', 'break_start' => 'break',
        'offline' => 'offline', 'auto_offline' => 'offline',
    ];

    public static function compute(User $user, string $date, ?NcWorkProfile $p = null): array
    {
        $p ??= NcWorkProfile::where('user_id', $user->id)->first();
        [$dayStart, $dayEnd] = NcWork::dayBounds($date);
        $until = now()->lt($dayEnd) ? now() : $dayEnd;

        $presence = self::presence($user->id, $dayStart, $until);
        $onCall = self::onCallMinutes($user->id, $dayStart, $dayEnd);

        $timeline = MatchmakingTimelineEvent::where('matchmaker_id', $user->id)
            ->whereBetween('created_at', [$dayStart, $dayEnd]);
        $byType = (clone $timeline)->selectRaw('event_type, COUNT(*) as n')->groupBy('event_type')->pluck('n', 'event_type');
        $touchedIds = (clone $timeline)->whereNotNull('lead_id')->distinct()->pluck('lead_id')
            ->merge(NcActivityEvent::where('user_id', $user->id)->where('type', 'lead_opened')
                ->whereBetween('happened_at', [$dayStart, $dayEnd])->whereNotNull('lead_id')->pluck('lead_id'))
            ->map(fn ($id) => (int) $id)->unique()->values();

        $changed = Lead::whereBetween('status_changed_at', [$dayStart, $dayEnd])
            ->where(fn ($q) => $q->where('assigned_to', $user->id)->orWhereIn('id', $touchedIds->all()));
        $statusCounts = (clone $changed)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')
            ->map(fn ($n) => (int) $n)->all();

        $row = [
            'first_online_at' => $presence['first_online_at'],
            'last_offline_at' => $presence['last_offline_at'],
            'active_minutes' => $presence['online'],
            'on_call_minutes' => $onCall,
            'break_minutes' => $presence['break'],
            'break_count' => $presence['break_count'],
            'leads_assigned' => Lead::where('assigned_to', $user->id)->whereBetween('assigned_at', [$dayStart, $dayEnd])->count(),
            'leads_touched' => $touchedIds->count(),
            'calls' => (int) ($byType['contact_call'] ?? 0),
            'whatsapps' => (int) ($byType['contact_whatsapp'] ?? 0),
            'status_counts' => $statusCounts,
            'verified_count' => Lead::where('assigned_to', $user->id)->where('status', 'verified')
                ->whereBetween('status_changed_at', [$dayStart, $dayEnd])->count(),
            'follow_ups_set' => NcActivityEvent::where('user_id', $user->id)->where('type', 'follow_up_set')
                ->whereBetween('happened_at', [$dayStart, $dayEnd])->count(),
            'follow_ups_overdue_end' => Lead::where('assigned_to', $user->id)
                ->whereDate('next_follow_up_at', '<=', $date)
                ->whereNotIn('status', Lead::NO_FOLLOW_UP_STATUSES)->count(),
        ];

        $row['late'] = self::isLate($user, $p, $date, $row['first_online_at']);
        $row['attendance'] = self::attendance($row, null);
        $row['target'] = NcWork::target($p);

        return $row;
    }

    public static function attendance(array $row, $reportAt): string
    {
        $active = (int) $row['active_minutes'];
        if (! $row['first_online_at'] || $active < NcWork::int('nc_half_minutes')) {
            return 'absent';
        }
        $reportOk = ! NcWork::int('nc_report_required') || $reportAt;
        if ($active >= NcWork::int('nc_full_minutes') && (int) $row['leads_touched'] >= NcWork::int('nc_full_min_leads') && $reportOk) {
            return 'full';
        }

        return 'half';
    }

    private static function isLate(User $user, ?NcWorkProfile $p, string $day, $firstOnline): bool
    {
        if (! $firstOnline || NcWork::type($user, $p) !== 'office' || ! NcWork::isWorkDay($p, $day)) {
            return false;
        }

        return Carbon::parse($firstOnline)->gt(NcWork::shiftStartOn($p, $day)->addMinutes(NcWork::int('nc_late_grace_minutes')));
    }

    /** Minutes Online and on Break between $from and $until, walking the presence events. */
    public static function presence(int $userId, Carbon $from, Carbon $until): array
    {
        $before = NcActivityEvent::where('user_id', $userId)->whereIn('type', array_keys(self::PRESENCE_AFTER))
            ->where('happened_at', '<', $from)->orderByDesc('happened_at')->orderByDesc('id')->first();
        $state = $before ? self::PRESENCE_AFTER[$before->type] : 'offline';
        $events = NcActivityEvent::where('user_id', $userId)->whereIn('type', array_keys(self::PRESENCE_AFTER))
            ->whereBetween('happened_at', [$from, $until])->orderBy('happened_at')->orderBy('id')->get();

        $secs = ['online' => 0, 'break' => 0, 'offline' => 0];
        $cursor = $from->copy();
        $first = $state === 'online' ? $from->copy() : null;
        $lastOff = null;
        $breaks = 0;

        foreach ($events as $e) {
            $at = $e->happened_at;
            $end = $at;
            // Auto-offline: the quiet minutes before it were not work.
            if ($e->type === 'auto_offline' && ! empty($e->meta['idle_from'])) {
                $idle = Carbon::parse($e->meta['idle_from']);
                if ($idle->between($cursor, $at)) {
                    $end = $idle;
                }
            }
            $secs[$state] += max(0, $cursor->diffInSeconds($end, false));
            $state = self::PRESENCE_AFTER[$e->type];
            $cursor = $at->copy();
            if ($state === 'online' && ! $first) {
                $first = $at->copy();
            }
            if ($e->type === 'break_start') {
                $breaks++;
            }
            if ($state === 'offline') {
                $lastOff = $at->copy();
            }
        }
        $secs[$state] += max(0, $cursor->diffInSeconds($until, false));

        return [
            'online' => intdiv((int) $secs['online'], 60),
            'break' => intdiv((int) $secs['break'], 60),
            'break_count' => $breaks,
            'first_online_at' => $first,
            'last_offline_at' => $lastOff,
        ];
    }

    // on_call_start (Call pressed) until the NC is back in the app (any later
    // event), at most nc_on_call_max_minutes each.
    private static function onCallMinutes(int $userId, Carbon $from, Carbon $to): int
    {
        $max = max(1, NcWork::int('nc_on_call_max_minutes')) * 60;
        $events = NcActivityEvent::where('user_id', $userId)->whereBetween('happened_at', [$from, $to->copy()->addMinutes(30)])
            ->orderBy('happened_at')->orderBy('id')->get(['type', 'happened_at']);
        $total = 0;
        $start = null;
        foreach ($events as $e) {
            if ($e->type === 'on_call_start') {
                if (! $start && $e->happened_at->lte($to)) {
                    $start = $e->happened_at;
                }

                continue;
            }
            if ($start && ! in_array($e->type, ['app_background'], true)) {
                $total += min($max, $start->diffInSeconds($e->happened_at));
                $start = null;
            }
        }
        if ($start) {
            $total += min($max, $start->diffInSeconds(now()->lt($to) ? now() : $to));
        }

        return intdiv((int) $total, 60);
    }

    /** Write (or refresh) the day's row. Keeps the admin's change and the report time. */
    public static function store(User $user, string $date): NcDailySummary
    {
        $row = self::compute($user, $date);
        unset($row['target']);
        $summary = NcDailySummary::where('user_id', $user->id)->whereDate('date', $date)->first()
            ?? new NcDailySummary(['user_id' => $user->id, 'date' => $date]);
        $row['attendance'] = self::attendance($row, $summary->report_submitted_at);
        $summary->fill($row)->save();

        return $summary;
    }

    public static function liveKey(int $userId, ?string $date = null): string
    {
        return 'nc_live_summary:' . $userId . ':' . ($date ?? NcWork::today());
    }

    /** Today's figures for the NC's own screens; 5 minutes in the cache. */
    public static function live(User $user): array
    {
        $row = Cache::remember(self::liveKey($user->id), 300, function () use ($user) {
            $r = self::compute($user, NcWork::today());
            foreach (['first_online_at', 'last_offline_at'] as $k) {
                $r[$k] = $r[$k]?->toIso8601String();
            }

            return $r;
        });

        return $row + [
            'follow_ups_due' => Lead::where('assigned_to', $user->id)->whereDate('next_follow_up_at', '<=', NcWork::today())
                ->whereNotIn('status', Lead::NO_FOLLOW_UP_STATUSES)->count(),
        ];
    }

    public static function forgetLive(int $userId): void
    {
        rescue(fn () => Cache::forget(self::liveKey($userId)), null, false);
    }

    public static function override(NcDailySummary $summary, string $attendance, string $reason, User $admin): void
    {
        $from = $summary->finalAttendance();
        $summary->forceFill([
            'attendance_override' => $attendance,
            'override_reason' => $reason,
            'override_by' => $admin->id,
            'override_at' => now(),
        ])->save();
        NcActivityEvent::record($summary->user_id, 'attendance_override', null,
            ['date' => $summary->date->toDateString(), 'from' => $from, 'to' => $attendance, 'reason' => $reason, 'by' => $admin->id]);
    }
}
