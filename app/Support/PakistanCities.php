<?php

namespace App\Support;

// A curated, alphabetical list of major Pakistani cities/towns — used
// wherever a "select your city" field defaults to Pakistan (e.g. the Nikah
// Counselor application). Deliberately not exhaustive (no equivalent
// cities-database file is bundled the way App\Support\CountryStates bundles
// countries/states) — <x-searchable-select> still accepts free text beyond
// this list, so a smaller town not listed here is never a hard block.
class PakistanCities
{
    public static function all(): array
    {
        return [
            'Abbottabad', 'Ahmedpur East', 'Attock', 'Bahawalnagar', 'Bahawalpur',
            'Bannu', 'Batgram', 'Bhakkar', 'Bhimber', 'Chakwal', 'Chaman', 'Charsadda',
            'Chichawatni', 'Chiniot', 'Chishtian', 'Dadu', 'Daska', 'Dera Ghazi Khan',
            'Dera Ismail Khan', 'Faisalabad', 'Gilgit', 'Gojra', 'Gujranwala', 'Gujrat',
            'Gwadar', 'Hafizabad', 'Hangu', 'Haripur', 'Hyderabad', 'Islamabad',
            'Jacobabad', 'Jamshoro', 'Jampur', 'Jaranwala', 'Jhang', 'Jhelum', 'Kabirwala',
            'Kamalia', 'Kamoke', 'Karachi', 'Kasur', 'Khairpur', 'Khanewal', 'Khanpur',
            'Kharian', 'Khushab', 'Khuzdar', 'Kohat', 'Kotli', 'Kot Addu', 'Lahore',
            'Larkana', 'Layyah', 'Lodhran', 'Loralai', 'Mailsi', 'Mandi Bahauddin',
            'Mansehra', 'Mardan', 'Mianwali', 'Mingora', 'Mirpur', 'Mirpur Khas',
            'Multan', 'Muridke', 'Murree', 'Muzaffarabad', 'Muzaffargarh', 'Narowal',
            'Nawabshah', 'Nowshera', 'Okara', 'Pakpattan', 'Pattoki', 'Peshawar',
            'Quetta', 'Rahim Yar Khan', 'Rawalpindi', 'Sadiqabad', 'Sahiwal', 'Sanghar',
            'Sargodha', 'Sheikhupura', 'Shikarpur', 'Sialkot', 'Sibi', 'Skardu',
            'Sukkur', 'Swabi', 'Swat', 'Taxila', 'Toba Tek Singh', 'Turbat', 'Vehari',
            'Wah Cantt', 'Wazirabad',
            // Owner, 2 Jan 2027: towns people write with their area.
            'Arifwala', 'Badin', 'Burewala', 'Depalpur', 'Dinga', 'Farooqabad', 'Fort Abbas', 'Ghotki',
            'Gujar Khan', 'Haroonabad', 'Hasilpur', 'Jalalpur Jattan', 'Kandhkot', 'Karak',
            'Kotri', 'Lakki Marwat', 'Lala Musa', 'Liaquatpur', 'Minchinabad', 'Mithi',
            'Nankana Sahib', 'Narang Mandi', 'Pasrur', 'Pindi Bhattian', 'Rajanpur',
            'Renala Khurd', 'Samundri', 'Shahdadkot', 'Shakargarh', 'Shorkot', 'Shujabad',
            'Sujawal', 'Talagang', 'Tandlianwala', 'Tando Adam', 'Tando Allahyar', 'Taunsa',
            'Thatta', 'Timergara', 'Umerkot', 'Zhob',
        ];
    }

    // Short forms and common misspellings people type (owner, 24 Dec 2026:
    // "agar koi lhr likhe, lhre likhe tu?"). Keys are lower case, no spaces.
    private const ALIASES = [
        'lhr' => 'Lahore', 'lhe' => 'Lahore', 'lahor' => 'Lahore', 'lhore' => 'Lahore', 'lhre' => 'Lahore', 'lahoor' => 'Lahore',
        'khi' => 'Karachi', 'krc' => 'Karachi', 'krachi' => 'Karachi', 'karchi' => 'Karachi',
        'isb' => 'Islamabad', 'isl' => 'Islamabad', 'islambad' => 'Islamabad', 'islamabd' => 'Islamabad',
        'rwp' => 'Rawalpindi', 'pindi' => 'Rawalpindi', 'rawlpindi' => 'Rawalpindi', 'rwl' => 'Rawalpindi',
        'fsd' => 'Faisalabad', 'lyallpur' => 'Faisalabad', 'faisalbad' => 'Faisalabad', 'fsl' => 'Faisalabad',
        'mul' => 'Multan', 'mltn' => 'Multan', 'mtn' => 'Multan', 'multn' => 'Multan',
        'grw' => 'Gujranwala', 'gujranwal' => 'Gujranwala', 'gjw' => 'Gujranwala',
        'skt' => 'Sialkot', 'pew' => 'Peshawar', 'psh' => 'Peshawar', 'peshawer' => 'Peshawar', 'pishawar' => 'Peshawar',
        'qta' => 'Quetta', 'kweta' => 'Quetta', 'hyd' => 'Hyderabad', 'sgd' => 'Sargodha', 'srgodha' => 'Sargodha',
        'bwp' => 'Bahawalpur', 'dgk' => 'Dera Ghazi Khan', 'dgkhan' => 'Dera Ghazi Khan', 'dik' => 'Dera Ismail Khan', 'dikhan' => 'Dera Ismail Khan',
        // 2 Jan 2027 (leads): Mandi Bahauddin as people write it.
        'mondibaodin' => 'Mandi Bahauddin', 'mandibaodin' => 'Mandi Bahauddin', 'mindibowdin' => 'Mandi Bahauddin', 'mandibowdin' => 'Mandi Bahauddin',
        'mandibahawadin' => 'Mandi Bahauddin', 'mandibhaudin' => 'Mandi Bahauddin', 'mainde bahauddin' => 'Mandi Bahauddin', 'mandibahaudin' => 'Mandi Bahauddin',
        'farooq abad' => 'Farooqabad',
        'ryk' => 'Rahim Yar Khan', 'tts' => 'Toba Tek Singh', 'mbd' => 'Mandi Bahauddin', 'shp' => 'Sheikhupura', 'skp' => 'Sheikhupura',
        'ajk' => 'Muzaffarabad', 'mzd' => 'Muzaffarabad', 'nwb' => 'Nawabshah', 'nawab shah' => 'Nawabshah',
        'lahore' => 'Lahore', 'لاہور' => 'Lahore', 'کراچی' => 'Karachi', 'اسلام آباد' => 'Islamabad', 'راولپنڈی' => 'Rawalpindi',
        'ملتان' => 'Multan', 'فیصل آباد' => 'Faisalabad', 'پشاور' => 'Peshawar', 'کوئٹہ' => 'Quetta', 'گوجرانوالہ' => 'Gujranwala',
        'سیالکوٹ' => 'Sialkot', 'حیدرآباد' => 'Hyderabad', 'سرگودھا' => 'Sargodha', 'بہاولپور' => 'Bahawalpur',
    ];

    // A listed city written exactly (any case, with or without spaces or
    // dots) or a known short form; no guessing.
    public static function exact(?string $raw): ?string
    {
        $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $raw), " .-/"));
        if ($key === '') {
            return null;
        }
        $compact = str_replace([' ', '.', '-'], '', $key);
        foreach (self::all() as $city) {
            $c = mb_strtolower($city);
            if ($c === $key || str_replace(' ', '', $c) === $compact) {
                return $city;
            }
        }

        return self::ALIASES[$key] ?? self::ALIASES[$compact] ?? null;
    }

    // The one city a typed value surely means, or null: exact name (any
    // case), a known short form, or the same consonants ("lhre" → l,h,r =
    // Lahore) when only one listed city has them.
    public static function canonical(?string $raw): ?string
    {
        $v = trim(preg_replace('/\s+/u', ' ', (string) $raw));
        if ($v === '') {
            return null;
        }
        $key = mb_strtolower($v);
        foreach (self::all() as $city) {
            if (mb_strtolower($city) === $key) {
                return $city;
            }
        }
        $compact = str_replace(' ', '', $key);
        if (isset(self::ALIASES[$key])) {
            return self::ALIASES[$key];
        }
        if (isset(self::ALIASES[$compact])) {
            return self::ALIASES[$compact];
        }
        $skel = self::skeleton($v);
        if (strlen($skel) < 3) {
            return null;
        }
        $hits = array_values(array_filter(self::all(), fn ($c) => self::skeleton($c) === $skel));
        if (count($hits) === 1) {
            return $hits[0];
        }

        // Any other spelling mistake ("Faislabad", "Sialcot", "Peshwar"): the
        // one listed city within a small number of letter changes, and clearly
        // closer than the next best, so a different town is never guessed.
        return self::closest($compact);
    }

    private static function closest(string $typed): ?string
    {
        if (mb_strlen($typed) < 4 || ! preg_match('/^[a-z]+$/', $typed)) {
            return null;
        }
        // 7 letters or fewer: one change only ("Sajawal" is Sujawal, not
        // Sahiwal; "Ghakhar" is not Bhakkar; owner, 2 Jan 2027).
        $allowed = mb_strlen($typed) <= 7 ? 1 : 2;
        $best = null;
        $bestD = PHP_INT_MAX;
        $second = PHP_INT_MAX;
        foreach (self::all() as $city) {
            // Same first letter only: "Farooq Abad" is not Haroonabad.
            if ($typed[0] !== mb_strtolower($city)[0]) {
                continue;
            }
            $d = levenshtein($typed, str_replace(' ', '', mb_strtolower($city)));
            if ($d < $bestD) {
                $second = $bestD;
                $bestD = $d;
                $best = $city;
            } elseif ($d < $second) {
                $second = $d;
            }
        }

        return ($bestD <= $allowed && $second > $bestD) ? $best : null;
    }

    // Suggestions for a half-typed or misspelled city: the canonical one
    // first, then listed cities whose consonants start the same way.
    public static function suggest(?string $raw, int $limit = 8): array
    {
        $out = [];
        if ($c = self::canonical($raw)) {
            $out[] = $c;
        }
        $skel = self::skeleton((string) $raw);
        if (strlen($skel) >= 2) {
            foreach (self::all() as $city) {
                if (str_starts_with(self::skeleton($city), $skel) && ! in_array($city, $out, true)) {
                    $out[] = $city;
                }
            }
        }

        return array_slice($out, 0, $limit);
    }

    // "Dera Ghazi Khan" → "drghzkhn": lower case latin letters without vowels.
    private static function skeleton(string $s): string
    {
        return preg_replace('/[aeiouy\s\W\d_]+/u', '', mb_strtolower($s));
    }
}
