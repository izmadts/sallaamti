<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class ChallengeParticipant extends Model
{
    protected $fillable = ['challenge_id', 'user_id', 'joined_at', 'days_done', 'current_streak', 'best_streak', 'last_checkin_on', 'completed_at', 'source'];

    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
            'last_checkin_on' => 'date',
            'completed_at' => 'datetime',
            // Production PDO returns uncast integer columns as strings.
            'days_done' => 'integer',
            'current_streak' => 'integer',
            'best_streak' => 'integer',
        ];
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function checkins(): HasMany
    {
        return $this->hasMany(ChallengeCheckin::class);
    }

    public function checkedInOn(CarbonInterface $day): bool
    {
        return $this->last_checkin_on !== null && $this->last_checkin_on->toDateString() === $day->toDateString();
    }

    /**
     * One tick per Pakistan date. Returns [ok, reason]: reason is one of
     * not_started, ended, window_closed, already, ok.
     *
     * @return array{0: bool, 1: string}
     */
    public function checkIn(?CarbonInterface $at = null, string $source = 'app'): array
    {
        $challenge = $this->challenge;
        $at ??= Challenge::now();
        $day = $at->copy()->setTimezone(Challenge::TZ)->startOfDay();

        if (! $challenge->hasStarted($at)) {
            return [false, 'not_started'];
        }
        if ($challenge->hasEnded($at)) {
            return [false, 'ended'];
        }
        if (! $challenge->isWindowOpen($at)) {
            return [false, 'window_closed'];
        }
        if ($this->checkedInOn($day)) {
            return [false, 'already'];
        }

        DB::transaction(function () use ($day, $source, $challenge) {
            $created = ChallengeCheckin::query()->insertOrIgnore([
                'challenge_participant_id' => $this->id,
                'challenge_id' => $challenge->id,
                'day' => $day->toDateString(),
                'source' => $source,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if (! $created) {
                return; // a parallel request already ticked today
            }
            $yesterday = $day->copy()->subDay()->toDateString();
            $streak = $this->last_checkin_on && $this->last_checkin_on->toDateString() === $yesterday ? $this->current_streak + 1 : 1;
            $this->days_done += 1;
            $this->current_streak = $streak;
            $this->best_streak = max($this->best_streak, $streak);
            $this->last_checkin_on = $day->toDateString();
            if ($this->completed_at === null && $this->days_done >= $challenge->target_days) {
                $this->completed_at = now();
            }
            $this->save();
        });
        $challenge->forgetCounters();

        return [true, 'ok'];
    }

    /**
     * Each day from joining (or the challenge start) to today, by its real
     * date: done (ticked), missed, today (not ticked yet) or today_done
     * (owner, 7 Dec 2026: the dots used to fill by count, so a missed day
     * looked ticked once the next day was).
     *
     * @return array<int, array{date: string, state: string}>
     */
    public function calendar(?CarbonInterface $at = null): array
    {
        $at ??= Challenge::now();
        $today = $at->copy()->setTimezone(Challenge::TZ)->startOfDay();
        $challenge = $this->challenge;
        $start = $this->joined_at ? $this->joined_at->copy()->setTimezone(Challenge::TZ)->startOfDay() : $today->copy();
        if ($challenge->starts_on && $start->lt($s = $challenge->starts_on->copy()->shiftTimezone(Challenge::TZ)->startOfDay())) {
            $start = $s;
        }
        $end = $today->copy();
        if ($challenge->ends_on && $end->gt($e = $challenge->ends_on->copy()->shiftTimezone(Challenge::TZ)->startOfDay())) {
            $end = $e;
        }
        if ($start->lt($end->copy()->subDays(120))) {
            $start = $end->copy()->subDays(120); // keep the list short
        }
        $ticked = $this->checkins()->whereBetween('day', [$start->toDateString(), $end->toDateString()])->pluck('day')
            ->map(fn ($d) => substr((string) $d, 0, 10))->flip();

        $out = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $date = $d->toDateString();
            $isToday = $date === $today->toDateString();
            $done = isset($ticked[$date]);
            $out[] = ['date' => $date, 'state' => $isToday ? ($done ? 'today_done' : 'today') : ($done ? 'done' : 'missed')];
        }

        return $out;
    }

    /** Streak shown to the member: drops to 0 once a whole day was missed. */
    public function liveStreak(?CarbonInterface $at = null): int
    {
        $at ??= Challenge::now();
        $today = $at->copy()->setTimezone(Challenge::TZ)->startOfDay();
        if (! $this->last_checkin_on) {
            return 0;
        }
        $last = $this->last_checkin_on->toDateString();

        return in_array($last, [$today->toDateString(), $today->copy()->subDay()->toDateString()], true) ? $this->current_streak : 0;
    }
}
