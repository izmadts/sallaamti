<?php

namespace App\Support;

use App\Models\NikahInterest;
use App\Models\NikahProfile;

/**
 * Owner, 1 Jan 2027: a member may send interest only when they meet the
 * receiver's own requirements (marital status, age range, minimum
 * education). A verified, never-married, educated woman was getting
 * interests from married, older, less educated men and asked whether to
 * delete her profile.
 *
 * Friendly rules, so nobody is shut out by missing data:
 * - only a requirement the receiver actually set counts; empty or "Any"
 *   never rules anyone out;
 * - a sender field we don't know (empty, or old free text outside the
 *   dropdown) does not rule them out either;
 * - if the receiver already showed interest in the sender, or they already
 *   have an accepted interest, nothing is checked.
 * Counselor / office proposals never come through here.
 */
class NikahRequirements
{
    /** Member app builds from here get can_send_interest, meets_requirements and the tabs. */
    public const FROM_BUILD = 81;

    public static function newBuild(?\Illuminate\Http\Request $request = null): bool
    {
        return (int) ($request ?? request())->header('X-App-Build') >= self::FROM_BUILD;
    }

    /** "At least" order for education. Other values have no level. */
    public const EDUCATION_RANK = [
        'Matric / O-Levels' => 1,
        'Intermediate / A-Levels' => 2,
        "Bachelor's" => 3,
        "Master's" => 4,
        'MPhil / MS' => 5,
        'PhD' => 6,
    ];

    /** Education values with no level: a requirement on one is an exact match. */
    public const EDUCATION_UNRANKED = ['Madrassah / Islamic Education', 'Other'];

    /**
     * Which of the receiver's requirements the sender does not meet:
     * a list of 'marital_status', 'age', 'education' ([] = all fine).
     */
    public static function failsFor(NikahProfile $sender, NikahProfile $receiver): array
    {
        $failed = [];

        // Marital status (khula is shown and chosen as divorced).
        $wanted = array_map([self::class, 'marital'], NikahOptions::prefList($receiver->pref_marital_status));
        $mine = self::marital($sender->marital_status);
        if ($wanted && $mine && ! in_array($mine, $wanted, true)) {
            $failed[] = 'marital_status';
        }

        // Age range: only the limits the receiver filled.
        $age = (int) $sender->age;
        if ($age > 0 && (($receiver->pref_min_age && $age < (int) $receiver->pref_min_age)
                || ($receiver->pref_max_age && $age > (int) $receiver->pref_max_age))) {
            $failed[] = 'age';
        }

        if (self::educationFails($sender->education, $receiver->pref_education)) {
            $failed[] = 'education';
        }

        return $failed;
    }

    public static function meets(NikahProfile $sender, NikahProfile $receiver): bool
    {
        return self::failsFor($sender, $receiver) === [];
    }

    /**
     * failsFor(), except nothing is checked when the receiver already showed
     * interest in the sender or the two already have an accepted interest.
     */
    public static function blockingFor(NikahProfile $sender, NikahProfile $receiver): array
    {
        $already = NikahInterest::where(function ($q) use ($sender, $receiver) {
            $q->where('sender_profile_id', $receiver->id)->where('receiver_profile_id', $sender->id)
                ->whereIn('status', ['pending', 'accepted']);
        })->orWhere(function ($q) use ($sender, $receiver) {
            $q->where('sender_profile_id', $sender->id)->where('receiver_profile_id', $receiver->id)
                ->where('status', 'accepted');
        })->exists();

        return $already ? [] : self::failsFor($sender, $receiver);
    }

    public static function marital(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : null;

        return $value === 'khula' ? 'divorced' : ($value ?: null);
    }

    /** The level (1-6) of an education value, null when it has none. */
    public static function educationRank(?string $value): ?int
    {
        $value = trim((string) $value);
        foreach (self::EDUCATION_RANK as $label => $rank) {
            if (strcasecmp($label, $value) === 0) {
                return $rank;
            }
        }

        return null;
    }

    /** One of the dropdown values (case ignored), or null. */
    public static function educationOption(?string $value): ?string
    {
        $value = trim((string) $value);
        foreach (NikahOptions::EDUCATION_LEVELS as $option) {
            if (strcasecmp($option, $value) === 0) {
                return $option;
            }
        }

        return null;
    }

    /**
     * Does $education fall short of the minimum $required? Empty, "Any",
     * "N/A" or an old free-text requirement = no requirement.
     */
    public static function educationFails(?string $education, ?string $required): bool
    {
        $required = NikahOptions::prefList($required)[0] ?? null;
        $required = self::educationOption($required);
        if (! $required || $required === 'N/A') {
            return false;
        }

        $have = self::educationOption($education);
        if (! $have) {
            return false; // unknown or old free text: not held against them
        }

        $needRank = self::educationRank($required);
        if ($needRank === null) {
            // Madrassah / Other: exactly that.
            return $have !== $required;
        }

        $haveRank = self::educationRank($have);

        // Madrassah / N/A / Other against a level: not met.
        return $haveRank === null || $haveRank < $needRank;
    }

    /**
     * Requirements the member hasn't filled yet (marital_status, age,
     * education). "Any" counts as filled. Used for the gentle reminder on
     * the web and in the app.
     */
    public static function missing(NikahProfile $profile): array
    {
        $missing = [];
        if (trim((string) $profile->pref_marital_status) === '') {
            $missing[] = 'marital_status';
        }
        if (! $profile->pref_min_age || ! $profile->pref_max_age) {
            $missing[] = 'age';
        }
        if (trim((string) $profile->pref_education) === '') {
            $missing[] = 'education';
        }

        return $missing;
    }

    /** Readable names of failed requirements, for messages. */
    public static function labels(array $failed): array
    {
        $names = ['marital_status' => __('db.marital status'), 'age' => __('db.age'), 'education' => __('db.education')];

        return array_values(array_map(fn ($k) => $names[$k] ?? $k, $failed));
    }
}
