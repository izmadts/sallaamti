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
