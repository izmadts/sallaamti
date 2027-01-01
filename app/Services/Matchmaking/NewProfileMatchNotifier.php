<?php

namespace App\Services\Matchmaking;

use App\Models\NikahBlock;
use App\Models\NikahInterest;
use App\Models\NikahProfile;
use App\Notifications\NikahNewMatchingProfile;
use App\Support\NikahOptions;
use Illuminate\Support\Collection;

/**
 * Owner, 22 Dec 2026: the moment a profile is verified, tell the members it
 * suits, so matches happen as soon as possible. Everyone is told, whether
 * their own profile is verified or still pending (for a pending member it is
 * a reason to finish: "a match is waiting").
 *
 * Who is told: the opposite gender, an active profile (verified or pending,
 * not rejected or suspended), in the same city or whose preferred city is
 * that city, and where the preferences fit BOTH ways (age range, sect,
 * marital status). Not anyone blocked either way, nor anyone who already
 * has an interest with this profile. At most DAILY_LIMIT such notifications
 * per member per day, so nobody gets flooded in a busy city.
 */
class NewProfileMatchNotifier
{
    public const DAILY_LIMIT = 3;

    /** The members to tell about $new (already filtered by the rules above). */
    public function recipientsFor(NikahProfile $new): Collection
    {
        $new->loadMissing('user');
        $gender = $new->user?->gender;
        $city = mb_strtolower(trim((string) $new->city));
        if (! in_array($gender, ['male', 'female'], true) || $city === '') {
            return collect();
        }

        $excluded = array_merge(
            [$new->id],
            NikahBlock::excludedProfileIds($new->id),
            NikahInterest::where('sender_profile_id', $new->id)->pluck('receiver_profile_id')->map(fn ($id) => (int) $id)->all(),
            NikahInterest::where('receiver_profile_id', $new->id)->pluck('sender_profile_id')->map(fn ($id) => (int) $id)->all(),
        );

        return NikahProfile::query()
            ->where('is_active', true)
            ->whereNull('suspended_at')
            ->where('is_demo', false)
            ->whereIn('verification_status', ['pending', 'verified'])
            ->whereNotIn('id', array_unique($excluded))
            ->where('user_id', '!=', $new->user_id)
            ->whereHas('user', fn ($q) => $q->where('gender', $gender === 'male' ? 'female' : 'male')->where('is_active', true))
            ->where(fn ($q) => $q->whereRaw('LOWER(TRIM(city)) = ?', [$city])->orWhereRaw('LOWER(TRIM(pref_city)) = ?', [$city]))
            ->with('user')
            ->get()
            // 1 Jan 2027: and each meets the other's requirements (incl. minimum education).
            ->filter(fn (NikahProfile $other) => $this->fits($other, $new) && $this->fits($new, $other)
                && \App\Support\NikahRequirements::meets($other, $new) && \App\Support\NikahRequirements::meets($new, $other))
            ->values();
    }

    /**
     * Does $candidate suit what $viewer asked for? Only preferences the viewer
     * actually set count; "Any" or empty never rules anyone out, and a
     * candidate field we don't know yet does not rule them out either.
     */
    public function fits(NikahProfile $viewer, NikahProfile $candidate): bool
    {
        $age = (int) $candidate->age;
        if ($age > 0) {
            if ($viewer->pref_min_age && $age < (int) $viewer->pref_min_age) {
                return false;
            }
            if ($viewer->pref_max_age && $age > (int) $viewer->pref_max_age) {
                return false;
            }
        }

        $sects = array_map('mb_strtolower', NikahOptions::prefList($viewer->pref_sect));
        if ($sects && $candidate->sect && ! in_array(mb_strtolower($candidate->sect), $sects, true)) {
            return false;
        }

        // Khula is shown and chosen as "divorced" (see the shared wizard).
        $marital = fn (?string $v) => $v === 'khula' ? 'divorced' : $v;
        $wanted = array_map($marital, NikahOptions::prefList($viewer->pref_marital_status));
        if ($wanted && $candidate->marital_status && ! in_array($marital($candidate->marital_status), $wanted, true)) {
            return false;
        }

        return true;
    }

    /** Tells every recipient (within the daily limit). Returns how many were told. */
    public function notifyFor(NikahProfile $new): int
    {
        $sent = 0;
        foreach ($this->recipientsFor($new) as $other) {
            $user = $other->user;
            if (! $user) {
                continue;
            }
            $today = $user->notifications()
                ->where('type', NikahNewMatchingProfile::class)
                ->where('created_at', '>=', now()->startOfDay())
                ->count();
            if ($today >= self::DAILY_LIMIT) {
                continue;
            }
            try {
                $user->notify(new NikahNewMatchingProfile($new, $other));
                $sent++;
            } catch (\Throwable $e) {
                \Log::warning("NewProfileMatchNotifier: user #{$user->id} not told about profile #{$new->id} — " . $e->getMessage());
            }
        }

        return $sent;
    }
}
