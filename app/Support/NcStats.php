<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\LeadStatusChange;
use App\Models\MatchmakingTimelineEvent;
use App\Models\NcActivityEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

// Owner, 29 Dec 2026: the NC dashboard (app and website, the same numbers):
// what happened in a period, like Google Analytics / Search Console (Today,
// Yesterday, This week, Last week, Last 7 / 28 days, This month, Last
// month, or own dates), each compared with the period before, plus where
// the counselor's leads stand right now. Every number opens the matching
// list of clients (applyMetric()).
class NcStats
{
    public const RANGES = ['today', 'yesterday', 'this_week', 'last_week', 'last_7', 'last_28', 'this_month', 'last_month', 'custom'];

    // Something that happened in the period. status => the leads that
    // reached that status then, while this counselor held them.
    public const PERIOD_METRICS = [
        'given' => null,
        'contacted' => ['reached'],
        'follow_up' => ['contacted'],
        'registered' => ['account_registered'],
        'pending_profile' => ['pending_payment'],
        'verified' => ['verified'],
        'closed' => ['not_interested', 'number_not_valid', 'closed'],
        'called' => null,
        'whatsapped' => null,
        'touched' => null,
    ];

    public static function rangeLabel(string $key): string
    {
        return match ($key) {
            'today' => __('db.Today'),
            'yesterday' => __('db.Yesterday'),
            'this_week' => __('db.This week'),
            'last_week' => __('db.Last week'),
            'last_7' => __('db.Last 7 days'),
            'last_28' => __('db.Last 28 days'),
            'this_month' => __('db.This month'),
            'last_month' => __('db.Last month'),
            default => __('db.Custom dates'),
        };
    }

    /**
     * A period in Pakistan time, and the one before it of the same length.
     *
     * @return array{key: string, from: Carbon, to: Carbon, prev_from: Carbon, prev_to: Carbon, label: string, from_date: string, to_date: string}
     */
    public static function range(?string $key, ?string $from = null, ?string $to = null): array
    {
        $key = in_array($key, self::RANGES, true) ? $key : 'today';
        $now = now(NcWork::TZ);
        $today = $now->copy()->startOfDay();

        [$start, $end] = match ($key) {
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            'this_week' => [$today->copy()->startOfWeek(Carbon::MONDAY), $today->copy()],
            'last_week' => [$today->copy()->startOfWeek(Carbon::MONDAY)->subWeek(), $today->copy()->startOfWeek(Carbon::MONDAY)->subDay()],
            'last_7' => [$today->copy()->subDays(6), $today->copy()],
            'last_28' => [$today->copy()->subDays(27), $today->copy()],
            'this_month' => [$today->copy()->startOfMonth(), $today->copy()],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'custom' => self::customDates($from, $to, $today),
            default => [$today->copy(), $today->copy()],
        };

        $days = (int) $start->diffInDays($end) + 1;
        // "This week / month" so far is compared with the same days before it.
        $prevStart = match ($key) {
            'this_month' => $start->copy()->subMonthNoOverflow(),
            'last_month' => $start->copy()->subMonthNoOverflow(),
            'this_week', 'last_week' => $start->copy()->subWeek(),
            default => $start->copy()->subDays($days),
        };
        $prevEnd = $key === 'last_month' ? $prevStart->copy()->endOfMonth()->startOfDay() : $prevStart->copy()->addDays($days - 1);

        $tz = config('app.timezone');

        return [
            'key' => $key,
            'label' => self::rangeLabel($key),
            'from_date' => $start->toDateString(),
            'to_date' => $end->toDateString(),
            'prev_from_date' => $prevStart->toDateString(),
            'prev_to_date' => $prevEnd->toDateString(),
            'from' => $start->copy()->startOfDay()->setTimezone($tz),
            'to' => $end->copy()->endOfDay()->setTimezone($tz),
            'prev_from' => $prevStart->copy()->startOfDay()->setTimezone($tz),
            'prev_to' => $prevEnd->copy()->endOfDay()->setTimezone($tz),
        ];
    }

    private static function customDates(?string $from, ?string $to, Carbon $today): array
    {
        $parse = fn ($d) => $d && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? Carbon::parse($d, NcWork::TZ)->startOfDay() : null;
        $start = $parse($from) ?? $today->copy();
        $end = $parse($to) ?? $start->copy();
        if ($end->lt($start)) {
            [$start, $end] = [$end, $start];
        }
        if ($end->gt($today)) {
            $end = $today->copy();
        }
        if ($start->lt($end->copy()->subDays(365))) {
            $start = $end->copy()->subDays(365);
        }

        return [$start, $end];
    }

    /** Lead ids for a period metric, for this counselor. */
    public static function metricLeadIds(User $user, string $metric, Carbon $from, Carbon $to): array
    {
        $statuses = self::PERIOD_METRICS[$metric] ?? null;
        if ($statuses) {
            return LeadStatusChange::where('assigned_to', $user->id)->whereIn('to_status', $statuses)
                ->whereBetween('changed_at', [$from, $to])->distinct()->pluck('lead_id')->map(fn ($id) => (int) $id)->all();
        }

        return match ($metric) {
            'given' => Lead::where('assigned_to', $user->id)->whereBetween('assigned_at', [$from, $to])->pluck('id')->all(),
            'called' => self::timelineLeadIds($user, ['contact_call'], $from, $to),
            'whatsapped' => self::timelineLeadIds($user, ['contact_whatsapp'], $from, $to),
            'touched' => array_values(array_unique(array_merge(
                self::timelineLeadIds($user, null, $from, $to),
                NcActivityEvent::where('user_id', $user->id)->where('type', 'lead_opened')->whereNotNull('lead_id')
                    ->whereBetween('happened_at', [$from, $to])->distinct()->pluck('lead_id')->map(fn ($id) => (int) $id)->all()
            ))),
            default => [],
        };
    }

    private static function timelineLeadIds(User $user, ?array $types, Carbon $from, Carbon $to): array
    {
        return MatchmakingTimelineEvent::where('matchmaker_id', $user->id)->whereNotNull('lead_id')
            ->when($types, fn ($q) => $q->whereIn('event_type', $types))
            ->whereBetween('created_at', [$from, $to])->distinct()->pluck('lead_id')->map(fn ($id) => (int) $id)->all();
    }

    private static function count(User $user, string $metric, Carbon $from, Carbon $to): int
    {
        if (in_array($metric, ['called', 'whatsapped'], true)) {
            return MatchmakingTimelineEvent::where('matchmaker_id', $user->id)
                ->where('event_type', $metric === 'called' ? 'contact_call' : 'contact_whatsapp')
                ->whereBetween('created_at', [$from, $to])->count();
        }

        return count(self::metricLeadIds($user, $metric, $from, $to));
    }

    /** The whole dashboard for one counselor and period. */
    public static function overview(User $user, array $range): array
    {
        $period = [];
        foreach (array_keys(self::PERIOD_METRICS) as $metric) {
            $now = self::count($user, $metric, $range['from'], $range['to']);
            $before = self::count($user, $metric, $range['prev_from'], $range['prev_to']);
            $period[] = [
                'key' => $metric,
                'count' => $now,
                'previous' => $before,
                'change_percent' => $before > 0 ? (int) round(($now - $before) * 100 / $before) : null,
                // Calls / WhatsApp count taps; the list shows the leads.
                'opens_list' => $metric !== 'closed',
            ] + self::metricText($metric);
        }

        $mine = Lead::where('assigned_to', $user->id);
        $byStatus = (clone $mine)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n);
        $statusNow = [];
        foreach (Lead::STATUSES as $key => $s) {
            if (in_array($key, Lead::INACTIVE_STATUSES, true)) {
                continue;
            }
            $statusNow[] = ['key' => $key, 'label' => Lead::statusLabel($key, true), 'count' => (int) ($byStatus[$key] ?? 0),
                'bg' => $s['bg'], 'fg' => $s['fg']];
        }
        $today = NcWork::today();

        return [
            'range' => collect($range)->only(['key', 'label', 'from_date', 'to_date', 'prev_from_date', 'prev_to_date'])->all(),
            'ranges' => collect(self::RANGES)->map(fn ($k) => ['key' => $k, 'label' => self::rangeLabel($k)])->values()->all(),
            'period' => $period,
            'now' => [
                'total' => (int) $byStatus->sum(),
                'calls_due_today' => (clone $mine)->whereDate('next_follow_up_at', '<=', $today)->whereNotIn('status', Lead::NO_FOLLOW_UP_STATUSES)->count(),
                'overdue' => (clone $mine)->whereDate('next_follow_up_at', '<', $today)->whereNotIn('status', Lead::NO_FOLLOW_UP_STATUSES)->count(),
                'statuses' => $statusNow,
                // 1 Jan 2027: the home screen's single leads section also shows batches out.
                'active_batches' => (clone $mine)->whereHas('proposalBatches', fn ($q) => $q->whereIn('status', ['sent', 'partially_responded']))->count(),
            ],
            'target' => [
                'daily' => NcWork::target(NcWork::profile($user)),
                'days' => (int) Carbon::parse($range['from_date'])->diffInDays(Carbon::parse($range['to_date'])) + 1,
            ],
        ];
    }

    private static function metricText(string $metric): array
    {
        return match ($metric) {
            'given' => ['label' => __('db.Leads given to you'), 'help' => __('db.New leads the office gave you in this period.'), 'icon' => '📥', 'color' => '#4f46e5'],
            'contacted' => ['label' => __('db.Contacted'), 'help' => __('db.Leads you reached for the first time (call or WhatsApp).'), 'icon' => '📞', 'color' => '#4338ca'],
            'follow_up' => ['label' => __('db.Put on follow-up'), 'help' => __('db.Leads you moved to Follow-up, to call again.'), 'icon' => '🔁', 'color' => '#ca8a04'],
            'registered' => ['label' => __('db.Account created'), 'help' => __('db.Clients who made their account on Sallaamti.'), 'icon' => '👤', 'color' => '#0891b2'],
            'pending_profile' => ['label' => __('db.Profile made, payment pending'), 'help' => __('db.Clients who filled their profile; the fee is still to come.'), 'icon' => '⏳', 'color' => '#ea580c'],
            'verified' => ['label' => __('db.Verified'), 'help' => __('db.Clients whose fee was confirmed and profile verified. This is your target.'), 'icon' => '✅', 'color' => '#059669'],
            'closed' => ['label' => __('db.Closed'), 'help' => __('db.Leads closed (wrong number, not interested, ...) with the admin\'s approval.'), 'icon' => '🔒', 'color' => '#6b7280'],
            'called' => ['label' => __('db.Calls'), 'help' => __('db.Times you pressed Call.'), 'icon' => '☎️', 'color' => '#2563eb'],
            'whatsapped' => ['label' => __('db.WhatsApp'), 'help' => __('db.Times you opened WhatsApp with a client.'), 'icon' => '💬', 'color' => '#16a34a'],
            default => ['label' => __('db.Leads worked on'), 'help' => __('db.Different leads you opened, called, messaged or updated.'), 'icon' => '👆', 'color' => '#0284c7'],
        };
    }

    /** Narrow a clients query to a period metric (?metric=verified&range=this_week). */
    public static function applyMetric(Builder $query, User $user, ?string $metric, ?string $rangeKey, ?string $from = null, ?string $to = null): ?array
    {
        if (! $metric || ! array_key_exists($metric, self::PERIOD_METRICS)) {
            return null;
        }
        $range = self::range($rangeKey, $from, $to);
        $query->whereIn('leads.id', self::metricLeadIds($user, $metric, $range['from'], $range['to']) ?: [0]);

        return ['metric' => $metric, 'label' => self::metricText($metric)['label'], 'range' => $range['key'],
            'range_label' => $range['label'], 'from_date' => $range['from_date'], 'to_date' => $range['to_date']];
    }
}
