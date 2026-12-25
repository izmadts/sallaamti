<?php

namespace App\Rules;

use App\Support\LoginLookup;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

// 'unique:users,phone' compares the exact stored text, so 03451234567 slipped
// past an account stored as +92 345 1234567 and the same person got a second
// account. Since 25 Dec 2026 phones arrive as 03XXXXXXXXX (NormalizeFormInput)
// while older accounts keep their old spelling, so this checks every spelling.
class PhoneNotTaken implements ValidationRule
{
    public function __construct(private readonly ?int $ignoreUserId = null)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && trim($value) !== '' && LoginLookup::phoneTaken($value, $this->ignoreUserId)) {
            $fail(__('db.This phone number is already registered to another account.'));
        }
    }
}
