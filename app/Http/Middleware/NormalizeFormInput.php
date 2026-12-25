<?php

namespace App\Http\Middleware;

use App\Support\LoginLookup;
use App\Support\PakistanCities;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Owner (24 Dec 2026): "logo ko fields ke format ka idea nahi hota... hamara
// backend bhi disturb na ho aur user ko dushwari bhi na ho". People (and older
// app builds) send the same phone, CNIC or name in many shapes. Before any
// controller validates or saves, this puts the common fields into one shape,
// so forms do not fail on format and the database stays clean. It only ever
// rewrites a value it is sure about; anything else is passed on untouched for
// the normal validation to judge.
class NormalizeFormInput
{
    private const PHONE_KEYS = [
        'phone', 'mobile', 'mobile_number', 'whatsapp', 'whatsapp_number',
        'guardian_contact', 'guardian_phone', 'contact_number', 'father_phone', 'mother_phone',
    ];

    private const NAME_KEYS = ['name', 'full_name', 'guardian_name', 'student_name', 'father_name', 'mother_name'];

    public function handle(Request $request, Closure $next): Response
    {
        $changes = [];

        foreach (self::PHONE_KEYS as $key) {
            $value = $request->input($key);
            if (is_string($value) && trim($value) !== '') {
                $phone = self::phone($value);
                if ($phone !== null && $phone !== $value) {
                    $changes[$key] = $phone;
                }
            }
        }

        $cnic = $request->input('cnic_number');
        if (is_string($cnic) && trim($cnic) !== '') {
            $digits = preg_replace('/\D/', '', self::asciiDigits($cnic));
            if (strlen($digits) === 13) {
                $changes['cnic_number'] = substr($digits, 0, 5).'-'.substr($digits, 5, 7).'-'.substr($digits, 12);
            }
        }

        // City: a short form or misspelling of a Pakistani city ("lhr",
        // "lahor", "pindi") is stored as the city's name; anything else stays.
        foreach (['city'] as $key) {
            $value = $request->input($key);
            if (is_string($value) && trim($value) !== '') {
                $city = PakistanCities::canonical($value);
                if ($city !== null && $city !== $value) {
                    $changes[$key] = $city;
                }
            }
        }

        foreach (self::NAME_KEYS as $key) {
            $value = $request->input($key);
            if (is_string($value)) {
                $clean = trim(preg_replace('/\s+/u', ' ', $value));
                if ($clean !== $value) {
                    $changes[$key] = $clean;
                }
            }
        }

        if ($changes !== []) {
            $request->merge($changes);
        }

        return $next($request);
    }

    // A Pakistani mobile in any spelling → 03XXXXXXXXX (the shape
    // LoginLookup stores). A number from abroad typed with + or 00 → +<digits>.
    // Anything else → null (left as typed).
    public static function phone(string $raw): ?string
    {
        $raw = self::asciiDigits(trim($raw));
        $plus = str_starts_with($raw, '+');
        $digits = preg_replace('/\D/', '', $raw);
        if ($digits === '') {
            return null;
        }

        $pk = LoginLookup::normalizePhone($digits);
        if ($pk !== null && preg_match('/^03\d{9}$/', $pk)) {
            return $pk;
        }

        if ($plus && strlen($digits) >= 8 && strlen($digits) <= 15) {
            return '+'.$digits;
        }
        if (str_starts_with($digits, '00') && strlen($digits) >= 10 && strlen($digits) <= 17) {
            return '+'.substr($digits, 2);
        }

        return null;
    }

    private static function asciiDigits(string $s): string
    {
        return strtr($s, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }
}
