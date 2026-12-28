<?php

namespace App\Support;

use App\Models\NcWorkProfile;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

// Owner, 28 Dec 2026 (developer note, Hissa 1): the rules of a Nikah
// Counselor's working day. Every number lives in Settings (Admin > NC
// Attendance > Rules) with the owner's defaults below, and every NC can
// have their own shift / work days / target on their work profile.
//
// Two kinds of NC (owner): "office" = CR, sits in the office and runs leads
// (10 to 4, six days, basic + commission); "online" = works from home,
// commission only. Not set on the profile = office for a CSR, else online.
class NcWork
{
    public const ROLES = ['matchmaker', 'matchmaker_trainee'];

    public const TYPES = ['office', 'online'];

    public const BREAK_REASONS = ['namaz', 'khana', 'zaati'];

    // Setting key => default.
    public const DEFAULTS = [
        'nc_daily_target' => 10,
        'nc_default_shift_start' => '10:00',
        'nc_default_shift_end' => '16:00',
        'nc_default_work_days' => '1,2,3,4,5,6',
        'nc_auto_offline_minutes' => 30,
        'nc_auto_offline_grace_minutes' => 5,
        'nc_on_call_max_minutes' => 30,
        'nc_full_minutes' => 240,
        'nc_half_minutes' => 120,
        'nc_full_min_leads' => 10,
        'nc_late_grace_minutes' => 15,
        'nc_activity_retention_days' => 30,
        'nc_office_lat' => '',
        'nc_office_lng' => '',
        'nc_office_radius_m' => 200,
        // The day report comes in Hissa 2; until it is switched on, a missing
        // report does not turn a full day into a half day.
        'nc_report_required' => 0,
    ];

    public static function setting(string $key): mixed
    {
        $value = rescue(fn () => Setting::get($key), null, false);

        return $value === null || $value === '' ? self::DEFAULTS[$key] : $value;
    }

    public static function int(string $key): int
    {
        return (int) self::setting($key);
    }

    public static function isCounselor(?User $user): bool
    {
        return (bool) $user?->hasAnyRole(self::ROLES);
    }

    public static function profile(User $user): NcWorkProfile
    {
        return NcWorkProfile::firstOrCreate(['user_id' => $user->id], ['presence' => 'offline']);
    }

    public static function type(User $user, ?NcWorkProfile $p = null): string
    {
        $p ??= NcWorkProfile::where('user_id', $user->id)->first();
        if ($p?->nc_type && in_array($p->nc_type, self::TYPES, true)) {
            return $p->nc_type;
        }

        return CustomerService::isCsr($user) ? 'office' : 'online';
    }

    public static function shiftStart(?NcWorkProfile $p): string
    {
        return $p?->shift_start ?: (string) self::setting('nc_default_shift_start');
    }

    public static function shiftEnd(?NcWorkProfile $p): string
    {
        return $p?->shift_end ?: (string) self::setting('nc_default_shift_end');
    }

    /** @return int[] ISO weekdays, 1 = Monday. */
    public static function workDays(?NcWorkProfile $p): array
    {
        $raw = $p?->work_days ?: (string) self::setting('nc_default_work_days');

        return array_values(array_filter(array_map('intval', explode(',', $raw)), fn ($d) => $d >= 1 && $d <= 7));
    }

    public static function isWorkDay(?NcWorkProfile $p, CarbonInterface|string $date): bool
    {
        $day = Carbon::parse(is_string($date) ? $date : $date->toDateString(), self::TZ);

        return in_array((int) $day->isoWeekday(), self::workDays($p), true);
    }

    public static function target(?NcWorkProfile $p): int
    {
        return $p?->daily_target ?: self::int('nc_daily_target');
    }

    // The app runs in UTC; an NC's day is a Pakistan day.
    public const TZ = 'Asia/Karachi';

    public static function today(): string
    {
        return now(self::TZ)->toDateString();
    }

    /** Start and end of a Pakistan day, in the app's timezone (for queries). */
    public static function dayBounds(CarbonInterface|string $date): array
    {
        $local = Carbon::parse(is_string($date) ? $date : $date->toDateString(), self::TZ)->startOfDay();

        return [$local->copy()->setTimezone(config('app.timezone')), $local->copy()->endOfDay()->setTimezone(config('app.timezone'))];
    }

    public static function shiftStartOn(?NcWorkProfile $p, CarbonInterface|string $date): Carbon
    {
        [$h, $m] = array_map('intval', explode(':', self::shiftStart($p) . ':0'));

        return Carbon::parse(is_string($date) ? $date : $date->toDateString(), self::TZ)->setTime($h, $m)
            ->setTimezone(config('app.timezone'));
    }

    /** Office lat/lng/radius, or null when the owner has not set the office yet. */
    public static function officeGeofence(): ?array
    {
        $lat = self::setting('nc_office_lat');
        $lng = self::setting('nc_office_lng');
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }

        return ['lat' => (float) $lat, 'lng' => (float) $lng, 'radius_m' => max(20, self::int('nc_office_radius_m'))];
    }

    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }

    /** Does this NC have to be at the office to go Online right now? */
    public static function needsGeofence(User $user, NcWorkProfile $p): bool
    {
        return self::type($user, $p) === 'office'
            && self::officeGeofence() !== null
            && ! ($p->geofence_exempt_until && $p->geofence_exempt_until->isFuture());
    }

    public static function consentText(): string
    {
        return __('db.While you work, the app records your activity: Online / Break / Offline, calls and status changes. Office counselors share their location only when they press Online. Nothing is tracked in secret.');
    }
}
