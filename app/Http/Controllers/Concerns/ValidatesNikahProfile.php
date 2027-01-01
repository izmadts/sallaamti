<?php

namespace App\Http\Controllers\Concerns;

use App\Models\NikahProfile;
use App\Support\NikahOptions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Lifted out of NikahProfileController unchanged so the single-page
// controller (edit/update) and the multi-step wizard controller
// (create) validate against the exact same rules — zero behavior drift.
trait ValidatesNikahProfile
{
    /**
     * @param bool $strict The 12 Dec 2026 rules (guardian relation and partner
     *        age/sect/marital status required). Web forms are always strict;
     *        the APIs pass false for app builds older than the shared wizard,
     *        so members on an old build aren't stuck on fields their app
     *        never shows.
     */
    protected function nikahProfileRules(?NikahProfile $profile = null, bool $strict = true, ?bool $minEducation = null): array
    {
        // Owner, 1 Jan 2027: minimum education (or Any) is required too, on
        // the web and on member-app builds that show it as required.
        $needEducation = ($minEducation ?? $strict) ? 'required' : 'nullable';
        $familyDetails = implode(',', NikahOptions::FAMILY_DETAIL_STATUSES);
        $need = $strict ? 'required' : 'nullable';

        return [
            // Verifiable birth date, not a self-reported age number — Nikah
            // profiles are adults-only, so this is the actual 18+ gate;
            // `age` gets derived from it automatically (see NikahProfile::booted()).
            'date_of_birth' => [
                'required',
                'date',
                'before_or_equal:' . now()->subYears(18)->toDateString(),
                'after:' . now()->subYears(100)->toDateString(),
            ],
            'height' => ['required', 'string', 'max:20'],
            'height_other' => ['nullable', 'required_if:height,Other', 'string', 'max:30'],
            'marital_status' => ['required', 'string', NikahOptions::maritalStatusRule()],
            'has_children' => ['required_if:marital_status,' . $familyDetails, 'nullable', 'boolean'],
            'children_count' => ['nullable', 'integer', 'min:1', 'max:20'],
            'living_situation' => ['required_if:marital_status,' . $familyDetails, 'nullable', 'string', 'in:alone,with_mother,with_father,with_maternal_grandparents,with_paternal_grandparents,with_children,other'],
            // Retired from every form (owner, 12 Dec 2026). Old app builds may
            // still send it; it is accepted and kept, never shown.
            'open_to_polygamy' => ['nullable', 'boolean'],
            'sect' => ['required', 'string', 'in:Sunni,Shia,Ahle Hadith,Deobandi,Other'],
            'sect_other' => ['nullable', 'required_if:sect,Other', 'string', 'max:100'],
            'caste' => ['nullable', 'string', 'max:100'],
            'prayer_frequency' => ['nullable', 'string', 'in:always,usually,sometimes,rarely'],
            'hijab_or_beard' => ['nullable', 'string', 'in:yes,no,sometimes'],
            'smokes' => ['nullable', 'string', 'in:no,occasionally,yes'],
            'diet' => ['nullable', 'string', 'in:halal_only,halal_mostly,no_restriction'],
            'education' => ['required', 'string', 'max:255'],
            'education_other' => ['nullable', 'required_if:education,Other', 'string', 'max:255'],
            'profession' => ['required', 'string', 'max:255'],
            // Not constrained to the cities table with `exists:` — same
            // reasoning as education above being a pick-or-type combo
            // rather than a strict enum: the ~150k imported cities aren't
            // perfectly complete, and hard-rejecting a real city a member
            // typed that we just don't have would be worse than accepting
            // free text here. Still blocks the obviously-not-a-city entries
            // the live-search's free-text fallback was letting through
            // (e.g. "30", a stray digit someone fat-fingered) — a real
            // city name always has at least one letter and more than one
            // character; this can't catch a non-numeric typo like a
            // mistyped username, only the unambiguous garbage.
            // \p{L} (any Unicode letter, with the /u modifier), not
            // [a-zA-Z] — the old ASCII-only check silently rejected a real
            // city typed in Urdu/Arabic script (no Latin letters), which is
            // very plausible for users here, leaving them stuck on this
            // step with a confusing "enter a real city name" error even
            // though they did.
            'city' => ['required', 'string', 'min:2', 'max:100', 'regex:/\p{L}/u'],
            // The one deliberately optional field in Basic Information —
            // everything else there (height, profession, country, state,
            // city) is required.
            'address' => ['nullable', 'string', 'max:255'],
            'state' => ['required', 'string', 'max:100'],
            'country' => ['required', 'string', 'max:100'],
            // Retired like open_to_polygamy above: accepted from old builds, never shown.
            'ethnicity' => ['nullable', 'string', 'max:100'],
            'languages' => ['nullable', 'array'],
            'languages.*' => ['string', 'max:50'],
            'language_other' => ['nullable', 'string', 'max:100'],
            'family_type' => ['nullable', 'string', 'max:150'],
            'guardian_name' => ['required', 'string', 'max:255'],
            'guardian_contact' => ['required', 'string', 'max:20'],
            'guardian_relation' => [$need, 'string', 'max:100'],
            'about' => ['nullable', 'string', 'max:2000'],
            'expectations' => ['required', 'string', 'max:2000'],
            // CNIC number is genuinely optional, in the UI and here —
            // members were avoiding the identity-verification step
            // altogether rather than upload a CNIC. Payment confirmation is
            // the verification signal (see Admin\NikahVerificationController
            // ::approve(), which only ever checked payment_status anyway).
            'cnic_number' => [
                'nullable',
                'string',
                'max:20',
                Rule::unique('nikah_profiles', 'cnic_number')->ignore($profile?->id),
            ],
            // CNIC front/back photo upload is retired entirely — a policy
            // change to stop collecting these images at all, everywhere.
            // Deliberately no rule here at all (not even 'nullable'): if a
            // stale client still posts these fields, $request->validate()
            // silently drops anything with no rule, so nothing gets stored.
            'photo' => ['nullable', 'image', 'max:4096'],
            'allow_photo_sharing' => ['nullable', 'boolean'],
            'visibility' => ['required', 'in:public,members_only,matchmaker_assisted,confidential'],
            'pref_min_age' => [$need, 'integer', 'min:18', 'max:100'],
            'pref_max_age' => [$need, 'integer', 'min:18', 'max:100', 'gte:pref_min_age'],
            'pref_city' => ['nullable', 'string', 'max:100'],
            // One value, a list (multi-select), or "Any".
            'pref_sect' => [$need, $this->prefListRule(NikahOptions::SECTS)],
            'pref_education' => [$needEducation, 'string', 'max:100'],
            'pref_marital_status' => [$need, $this->prefListRule(array_keys(NikahOptions::MARITAL_STATUSES))],
            'pref_income' => ['nullable', 'string', 'max:255'],
            'pref_other' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function nikahProfileMessages(): array
    {
        return [
            'cnic_number.unique' => __('db.This CNIC number is already registered to another profile.'),
            'date_of_birth.before_or_equal' => __('db.You must be at least 18 years old to create a Nikah profile.'),
            'date_of_birth.after' => __('db.Please enter a valid date of birth.'),
            'pref_education.required' => __('db.Please choose the minimum education (or Any).'),
            'has_children.required_if' => __('db.Please let us know if you have children.'),
            'living_situation.required_if' => __('db.Please let us know who you currently live with.'),
            'city.regex' => __('db.Please enter a real city name.'),
        ];
    }

    /**
     * A partner preference that may be a single string ("Sunni"), a
     * comma-joined string ("Sunni,Deobandi"), an array from a multi-select,
     * or "Any". Older profiles stored free text in pref_sect, so a single
     * unknown string is still let through; a list must use known values.
     */
    protected function prefListRule(array $allowed): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($allowed) {
            if (is_string($value)) {
                if (mb_strlen($value) > 255) {
                    $fail(__('db.Please choose from the list.'));
                }
                return;
            }
            if (!is_array($value) || $value === []) {
                $fail(__('db.Please choose at least one option.'));
                return;
            }
            foreach ($value as $v) {
                if (!is_string($v) || ($v !== NikahOptions::ANY && !in_array($v, $allowed, true))) {
                    $fail(__('db.Please choose from the list.'));
                    return;
                }
            }
        };
    }

    /**
     * The shared clean-up every save path applies after validation: lists to
     * their stored string, and "Other" education to the typed text.
     */
    protected function normalizeNikahInput(array $validated): array
    {
        foreach (['pref_sect', 'pref_marital_status'] as $key) {
            if (array_key_exists($key, $validated)) {
                $validated[$key] = NikahOptions::prefStore($validated[$key]);
            }
        }

        if (array_key_exists('education', $validated) && $validated['education'] === 'Other') {
            $validated['education'] = trim((string) ($validated['education_other'] ?? '')) ?: 'Other';
        }
        unset($validated['education_other']);

        return $validated;
    }

    protected function validateProfile(Request $request, ?NikahProfile $profile = null): array
    {
        return $request->validate($this->nikahProfileRules($profile), $this->nikahProfileMessages());
    }

    // The "Other" sect option pairs with a free-text box (sect_other) that only
    // gets validated/shown when it's selected — resolve that pair down to the
    // single string that actually gets stored.
    protected function resolveSect(Request $request): ?string
    {
        if ($request->input('sect') === 'Other') {
            return $request->input('sect_other');
        }
        return $request->input('sect');
    }

    // Same "Other" pattern as sect above, for the height dropdown.
    protected function resolveHeight(Request $request): ?string
    {
        if ($request->input('height') === 'Other') {
            return $request->input('height_other');
        }
        return $request->input('height');
    }

    // Language is a multi-select checkbox group (languages[]) plus a free-text
    // "other" box for anything not in the common list — both collapse down to
    // the single comma-separated string the `language` column stores.
    protected function resolveLanguage(Request $request): ?string
    {
        $selected = collect($request->input('languages', []))->filter();

        if ($request->filled('language_other')) {
            $selected->push(trim($request->input('language_other')));
        }

        return $selected->isEmpty() ? null : $selected->implode(', ');
    }
}
