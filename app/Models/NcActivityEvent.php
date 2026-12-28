<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Raw activity of a Nikah Counselor (owner, 28 Dec 2026): presence changes,
// app foreground/background, calls, opened leads. Small rows, kept for
// nc_activity_retention_days (nc:prune-activity) and read by NcDaySummary.
class NcActivityEvent extends Model
{
    const UPDATED_AT = null;

    // Presence (written by the server).
    public const PRESENCE_TYPES = ['online', 'break_start', 'break_end', 'offline', 'auto_offline'];

    // What the NC app / web panel may send in a batch.
    public const CLIENT_TYPES = ['app_foreground', 'app_background', 'on_call_start', 'on_call_end', 'lead_opened', 'note_added'];

    // Written by the server when it happens.
    public const SERVER_TYPES = ['follow_up_set', 'attendance_override'];

    protected $fillable = ['user_id', 'type', 'lead_id', 'meta', 'happened_at'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'lead_id' => 'integer',
            'meta' => 'array',
            'happened_at' => 'datetime',
        ];
    }

    // A counselor opened a client (app or web). Once per lead per 10 minutes.
    public static function leadOpened(?User $user, int $leadId): void
    {
        if (! $user || ! \App\Support\NcWork::isCounselor($user)) {
            return;
        }
        $recent = static::where('user_id', $user->id)->where('type', 'lead_opened')->where('lead_id', $leadId)
            ->where('happened_at', '>=', now()->subMinutes(10))->exists();
        if (! $recent) {
            static::record($user->id, 'lead_opened', $leadId);
        }
    }

    public static function record(int $userId, string $type, ?int $leadId = null, array $meta = [], $at = null): void
    {
        rescue(fn () => static::create([
            'user_id' => $userId,
            'type' => $type,
            'lead_id' => $leadId,
            'meta' => $meta ?: null,
            'happened_at' => $at ?? now(),
        ]), null, true);
    }
}
