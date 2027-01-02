<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\LeadStatusChange;
use App\Models\MatchmakerApplication;
use App\Models\MatchmakingTimelineEvent;
use App\Models\NcDailySummary;
use Illuminate\Support\Carbon;

// Owner, 2 Jan 2027: Admin > Nikah Counselor Applications gets the team's
// performance like Google Search Console: a period (Today, Yesterday, This
// week, ... or own dates, NcStats::range()), every number compared with
// the period before, and a leaderboard of counselors. One grouped query per
// figure for the whole team, never one per counselor.
class NcTeamStats
{
    /** key => [label, icon, colour]. Order = order of the cards. */
    public const METRICS = [
        'given' => ['Leads given', '📥', '#4f46e5'],
        'contacted' => ['Contacted', '📞', '#0284c7'],
        'registered' => ['Registered', '📝', '#7c3aed'],
        'verified' => ['Verified', '✅', '#059669'],
        'called' => ['Calls', '☎️', '#16a34a'],
        'whatsapped' => ['WhatsApps', '💬', '#15803d'],
        'online_hours' => ['Online hours', '⏱️', '#0f766e'],
        'closed' => ['Closed', '🔒', '#6b7280'],
    ];

    /** Pipeline cards: people joining the team in the period. */
    public const PIPELINE = [
        'applications' => ['New applications', '🙋', '#d97706'],
        'certified' => ['Newly certified', '🎓', '#be185d'],
    ];

    /**
     * Each counselor's figures for one period.
     *
     * @param  int[]  $userIds
     * @return array<int, array<string, int|float>>
     */
    public static function perUser(array $userIds, Carbon $from, Carbon $to): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if ($userIds === []) {
            return [];
        }

        $given = Lead::whereIn('assigned_to', $userIds)->whereBetween('assigned_at', [$from, $to])
            ->selectRaw('assigned_to as uid, COUNT(*) as n')->groupBy('assigned_to')->pluck('n', 'uid');

        $status = fn (array $to_) => LeadStatusChange::whereIn('assigned_to', $userIds)->whereIn('to_status', $to_)
            ->whereBetween('changed_at', [$from, $to])
            ->selectRaw('assigned_to as uid, COUNT(DISTINCT lead_id) as n')->groupBy('assigned_to')->pluck('n', 'uid');
        $contacted = $status(NcStats::PERIOD_METRICS['contacted']);
        $registered = $status(NcStats::PERIOD_METRICS['registered']);
        $verified = $status(NcStats::PERIOD_METRICS['verified']);
        $closed = $status(NcStats::PERIOD_METRICS['closed']);

        $taps = MatchmakingTimelineEvent::whereIn('matchmaker_id', $userIds)
            ->whereIn('event_type', ['contact_call', 'contact_whatsapp'])
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('matchmaker_id as uid, event_type, COUNT(*) as n')->groupBy('matchmaker_id', 'event_type')->get();

        // Online time from the stored day summaries (kept nightly).
        $minutes = rescue(fn () => NcDailySummary::whereIn('user_id', $userIds)
            ->whereBetween('date', [$from->copy()->setTimezone(NcWork::TZ)->toDateString(), $to->copy()->setTimezone(NcWork::TZ)->toDateString()])
            ->selectRaw('user_id as uid, SUM(active_minutes) as n')->groupBy('user_id')->pluck('n', 'uid'), collect(), false);

        $out = [];
        foreach ($userIds as $id) {
            $out[$id] = [
                'given' => (int) ($given[$id] ?? 0),
                'contacted' => (int) ($contacted[$id] ?? 0),
                'registered' => (int) ($registered[$id] ?? 0),
                'verified' => (int) ($verified[$id] ?? 0),
                'called' => (int) ($taps->first(fn ($r) => (int) $r->uid === $id && $r->event_type === 'contact_call')?->n ?? 0),
                'whatsapped' => (int) ($taps->first(fn ($r) => (int) $r->uid === $id && $r->event_type === 'contact_whatsapp')?->n ?? 0),
                'online_hours' => round(((int) ($minutes[$id] ?? 0)) / 60, 1),
                'closed' => (int) ($closed[$id] ?? 0),
            ];
        }

        return $out;
    }

    /** Applications and certifications in the period (the whole pipeline). */
    public static function pipeline(Carbon $from, Carbon $to): array
    {
        return [
            'applications' => MatchmakerApplication::whereBetween('created_at', [$from, $to])->count(),
            'certified' => MatchmakerApplication::whereBetween('certified_at', [$from, $to])->count(),
        ];
    }

    /**
     * Team cards for a period, each with the period before.
     *
     * @param  int[]  $userIds
     */
    public static function cards(array $userIds, array $range): array
    {
        $sum = function (array $rows) {
            $t = array_fill_keys(array_keys(self::METRICS), 0);
            foreach ($rows as $r) {
                foreach ($t as $k => $v) {
                    $t[$k] = $v + ($r[$k] ?? 0);
                }
            }
            $t['online_hours'] = round($t['online_hours'], 1);

            return $t;
        };

        $now = $sum(self::perUser($userIds, $range['from'], $range['to'])) + self::pipeline($range['from'], $range['to']);
        $before = $sum(self::perUser($userIds, $range['prev_from'], $range['prev_to'])) + self::pipeline($range['prev_from'], $range['prev_to']);

        $cards = [];
        foreach (self::METRICS + self::PIPELINE as $key => [$label, $icon, $color]) {
            $n = $now[$key];
            $p = $before[$key];
            $cards[] = [
                'key' => $key, 'label' => $label, 'icon' => $icon, 'color' => $color,
                'count' => $n, 'previous' => $p,
                'change_percent' => $p > 0 ? (int) round(($n - $p) * 100 / $p) : null,
            ];
        }

        return $cards;
    }
}
