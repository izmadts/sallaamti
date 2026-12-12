<?php

namespace App\Support;

/**
 * The one list of nikah profile choices, shared by every wizard and form:
 * the website, the admin wizard, the member app API and the Nikah Counselor
 * app API (owner, 12 Dec 2026: "sary wizard same flow ma hony chahy").
 *
 * Labels are English keys for __('db.…'); Urdu comes from the translations
 * table (see the 2026_12_12 nikah wizard translations migration).
 */
class NikahOptions
{
    /** Stored value meaning "no preference" in pref_sect / pref_marital_status. */
    public const ANY = 'Any';

    public const MARITAL_STATUSES = [
        'never_married' => 'Never Married',
        'divorced' => 'Divorced',
        'khula' => 'Khula',
        'widowed' => 'Widowed',
        'separated' => 'Separated',
        'married' => 'Married',
    ];

    /** Statuses that are asked about children and who they live with. */
    public const FAMILY_DETAIL_STATUSES = ['divorced', 'khula', 'widowed', 'separated', 'married'];

    public const SECTS = ['Sunni', 'Shia', 'Ahle Hadith', 'Deobandi', 'Other'];

    public const EDUCATION_LEVELS = [
        'Matric / O-Levels',
        'Intermediate / A-Levels',
        "Bachelor's",
        "Master's",
        'MPhil / MS',
        'PhD',
        'Madrassah / Islamic Education',
        'N/A',
        'Other',
    ];

    /** The guardian's relation to the person the profile is for. */
    public const GUARDIAN_RELATIONS = ['Self', 'Father', 'Mother', 'Brother', 'Sister', 'Uncle', 'Aunt', 'Grandfather', 'Grandmother', 'Other'];

    public const FAMILY_TYPES = ['Elite', 'High Class', 'Middle', 'Lower Middle'];

    public const LANGUAGES = ['Urdu', 'English', 'Punjabi', 'Pashto', 'Sindhi', 'Saraiki', 'Balochi'];

    /** Wizard steps, in the order every client shows them. */
    public const STEPS = [
        'basic' => 'Basic Info',
        'deen' => 'Deen & Education',
        'family' => 'Family & Guardian',
        'about' => 'About & Partner Preferences',
        'verification' => 'Photo & Visibility',
    ];

    public static function maritalStatusRule(): string
    {
        return 'in:'.implode(',', array_keys(self::MARITAL_STATUSES));
    }

    /** "5'9\"" style stored values, 4'0" to 7'0". */
    public static function heights(): array
    {
        $out = [];
        for ($ft = 4; $ft <= 7; $ft++) {
            for ($in = 0; $in <= 11; $in++) {
                if ($ft === 7 && $in > 0) {
                    break;
                }
                $out[] = $ft."'".$in.'"';
            }
        }

        return $out;
    }

    /**
     * "5 ft 9 in" / "5 فٹ 9 انچ" for a stored "5'9\"". The stored form reads
     * backwards in Urdu ("9'5) because the quote marks flip in RTL. Anything
     * that isn't feet-and-inches (an "Other" value typed in) comes back as is.
     */
    public static function heightLabel(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }
        if (! preg_match('/^(\d)\'(\d{1,2})"$/', trim($value), $m)) {
            return $value;
        }

        // Not __('db.in'): that key already means 'in' ("میں") elsewhere.
        [$ft, $in] = app()->getLocale() === 'ur' ? ['فٹ', 'انچ'] : ['ft', 'in'];

        return $m[1].' '.$ft.' '.$m[2].' '.$in;
    }

    /** value => label, for a height <select>. */
    public static function heightChoices(): array
    {
        $out = [];
        foreach (self::heights() as $h) {
            $out[$h] = self::heightLabel($h);
        }

        return $out;
    }

    public static function maritalStatusLabel(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return __('db.'.(self::MARITAL_STATUSES[$value] ?? ucfirst(str_replace('_', ' ', $value))));
    }

    /**
     * pref_sect / pref_marital_status hold one value, several values joined
     * by commas, or "Any". Old profiles may hold "" (meant any). Returns the
     * chosen values, or [] for "any".
     */
    public static function prefList(null|string|array $stored): array
    {
        $values = is_array($stored) ? $stored : explode(',', (string) $stored);
        $values = array_values(array_unique(array_filter(array_map('trim', $values), fn ($v) => $v !== '')));

        return in_array(self::ANY, $values, true) ? [] : $values;
    }

    /** What to store for a multi-select submitted as an array or a string. */
    public static function prefStore(null|string|array $submitted): ?string
    {
        if ($submitted === null || $submitted === '' || $submitted === []) {
            return null;
        }
        $values = self::prefList($submitted);

        return $values === [] ? self::ANY : implode(',', $values);
    }

    /** A readable line for a stored preference: "Any" or "Sunni, Deobandi". */
    public static function prefLabel(?string $stored, bool $maritalStatus = false): string
    {
        $values = self::prefList($stored);
        if ($values === []) {
            return __('db.Any');
        }

        return implode(', ', array_map(
            fn ($v) => $maritalStatus ? (self::maritalStatusLabel($v) ?? $v) : __('db.'.$v),
            $values
        ));
    }
}
