<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

// Owner (6 Dec 2026): Quran admissions arrived with numbers like
// +923001234567 and +1234567890. A real contact number is needed to send the
// class link, so placeholder-style numbers are refused: a run of 1234567 /
// 7654321 or the same digit seven times in a row, or too few digits.
class NotFakePhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        if (strlen($digits) < 10 || strlen($digits) > 15
            || str_contains($digits, '1234567') || str_contains($digits, '7654321')
            || preg_match('/(\d)\1{6}/', $digits)) {
            $fail(__('db.Please enter a real WhatsApp number, so we can send you the class link.'));
        }
    }
}
