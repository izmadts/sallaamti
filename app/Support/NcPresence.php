<?php

namespace App\Support;

use App\Models\NcActivityEvent;
use App\Models\NcWorkProfile;
use App\Models\User;
use App\Notifications\NcInactivityReminder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

// Owner, 28 Dec 2026: Online / Break / Offline, like a rider app, on the NC
// app and the web counselor panel. Nothing is recorded before the NC has
// read and accepted the consent text once. Office NCs go Online only inside
// the office (checked once, when they press Online; no live tracking).
// Online with no interaction for nc_auto_offline_minutes: a push reminder,
// then Offline (auto_offline) nc_auto_offline_grace_minutes later. A call
// started from the app counts as work (on_call), up to nc_on_call_max_minutes.
class NcPresence
{
    public static function payload(User $user): array
    {
        $p = NcWork::profile($user);

        return [
            'state' => $p->presence ?: 'offline',
            'since' => $p->presence_since?->toIso8601String(),
            'break_reason' => $p->presence === 'break' ? $p->break_reason : null,
            'break_reasons' => collect(NcWork::BREAK_REASONS)->map(fn ($r) => ['value' => $r, 'label' => self::breakLabel($r)])->values(),
            'consent_needed' => ! $p->consent_at,
            'consent_text' => NcWork::consentText(),
            'nc_type' => NcWork::type($user, $p),
            'needs_location' => NcWork::needsGeofence($user, $p),
            'shift_start' => NcWork::shiftStart($p),
            'shift_end' => NcWork::shiftEnd($p),
            'auto_offline_minutes' => NcWork::int('nc_auto_offline_minutes'),
        ];
    }

    public static function breakLabel(string $reason): string
    {
        return match ($reason) {
            'namaz' => __('db.Prayer'),
            'khana' => __('db.Meal'),
            default => __('db.Personal work'),
        };
    }

    /**
     * @param  array{reason?: string, consent?: bool, lat?: float|string|null, lng?: float|string|null}  $input
     */
    public static function change(User $user, string $state, array $input = []): NcWorkProfile
    {
        $p = NcWork::profile($user);
        $now = now();

        if (! $p->consent_at) {
            if (empty($input['consent'])) {
                throw ValidationException::withMessages(['consent' => __('db.Please read and accept how your work activity is recorded first.')]);
            }
            $p->consent_at = $now;
        }

        $from = $p->presence ?: 'offline';

        if ($state === 'online') {
            if ($from === 'online') {
                $p->save();

                return $p;
            }
            $meta = [];
            if ($from === 'offline' && NcWork::needsGeofence($user, $p)) {
                $meta = self::checkOffice($input);
            }
            NcActivityEvent::record($user->id, $from === 'break' ? 'break_end' : 'online', null, $meta, $now);
            $p->break_reason = null;
        } elseif ($state === 'break') {
            if ($from === 'offline') {
                throw ValidationException::withMessages(['state' => __('db.Go Online first, then take a break.')]);
            }
            $reason = $input['reason'] ?? null;
            if (! in_array($reason, NcWork::BREAK_REASONS, true)) {
                throw ValidationException::withMessages(['reason' => __('db.Please choose why you are taking a break.')]);
            }
            if ($from === 'break' && $p->break_reason === $reason) {
                return $p;
            }
            NcActivityEvent::record($user->id, 'break_start', null, ['reason' => $reason], $now);
            $p->break_reason = $reason;
        } else {
            if ($from === 'offline') {
                $p->save();

                return $p;
            }
            NcActivityEvent::record($user->id, 'offline', null, [], $now);
            $p->break_reason = null;
        }

        $p->presence = $state;
        $p->presence_since = $now;
        $p->last_interaction_at = $now;
        $p->inactivity_reminded_at = null;
        $p->on_call_since = null;
        $p->save();
        NcDaySummary::forgetLive($user->id);

        return $p;
    }

    private static function checkOffice(array $input): array
    {
        $office = NcWork::officeGeofence();
        $lat = $input['lat'] ?? null;
        $lng = $input['lng'] ?? null;
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            throw ValidationException::withMessages(['location' => __('db.Turn on location so we can check you are at the office, then press Online again.')]);
        }
        $distance = NcWork::distanceMeters((float) $lat, (float) $lng, $office['lat'], $office['lng']);
        if ($distance > $office['radius_m']) {
            throw ValidationException::withMessages(['location' => __('db.Go Online from the office, or ask the admin for permission.')]);
        }

        // Only how far from the office, never the coordinates themselves.
        return ['distance_m' => (int) round($distance)];
    }

    // Any request from an NC who is Online or on Break counts as using the
    // app. One write a minute at most.
    public static function touch(User $user): void
    {
        $p = NcWorkProfile::where('user_id', $user->id)->first();
        if (! $p || ($p->presence ?: 'offline') === 'offline') {
            return;
        }
        if ($p->last_interaction_at && $p->last_interaction_at->gt(now()->subMinute()) && ! $p->inactivity_reminded_at) {
            return;
        }
        $p->forceFill(['last_interaction_at' => now(), 'inactivity_reminded_at' => null, 'on_call_since' => null])->save();
    }

    // The NC pressed Call: the dialer opens and the app goes to the back.
    // That time is work, not inactivity.
    public static function callStarted(User $user, ?int $leadId): void
    {
        $p = NcWorkProfile::where('user_id', $user->id)->first();
        if (! $p || ($p->presence ?: 'offline') === 'offline') {
            return;
        }
        $p->forceFill(['on_call_since' => now(), 'last_interaction_at' => now(), 'inactivity_reminded_at' => null])->save();
        NcActivityEvent::record($user->id, 'on_call_start', $leadId);
    }

    /** Remind, then switch off, counselors Online with nothing happening. */
    public static function sweep(): array
    {
        $idleMinutes = max(5, NcWork::int('nc_auto_offline_minutes'));
        $grace = max(1, NcWork::int('nc_auto_offline_grace_minutes'));
        $callMax = max(1, NcWork::int('nc_on_call_max_minutes'));
        $now = now();
        $reminded = 0;
        $offline = 0;

        NcWorkProfile::where('presence', 'online')->get()->each(function (NcWorkProfile $p) use ($idleMinutes, $grace, $callMax, $now, &$reminded, &$offline) {
            if ($p->on_call_since && $p->on_call_since->gt($now->copy()->subMinutes($callMax))) {
                return;
            }
            $lastSeen = collect([$p->last_interaction_at, $p->presence_since,
                $p->on_call_since?->copy()->addMinutes($callMax)])->filter()->max();
            if ($lastSeen && $lastSeen->gt($now->copy()->subMinutes($idleMinutes))) {
                return;
            }
            if (! $p->inactivity_reminded_at) {
                $p->forceFill(['inactivity_reminded_at' => $now])->save();
                rescue(fn () => $p->user?->notify(new NcInactivityReminder($grace)), null, true);
                $reminded++;

                return;
            }
            if ($p->inactivity_reminded_at->gt($now->copy()->subMinutes($grace))) {
                return;
            }
            NcActivityEvent::record($p->user_id, 'auto_offline', null, ['idle_from' => $lastSeen?->toIso8601String()], $now);
            $p->forceFill(['presence' => 'offline', 'presence_since' => $now, 'break_reason' => null,
                'inactivity_reminded_at' => null, 'on_call_since' => null])->save();
            NcDaySummary::forgetLive($p->user_id);
            $offline++;
        });

        return ['reminded' => $reminded, 'offline' => $offline];
    }
}
