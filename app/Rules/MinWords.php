<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

// Owner, 2 Jan 2027: a family counseling request needs the problem explained
// (at least 100 words, Urdu or English), not two or four words.
class MinWords implements ValidationRule
{
    public const COUNSELING = 100;

    // Urgent / safety: someone in danger is not held up by a long form.
    public const COUNSELING_URGENT = 30;

    public function __construct(private int $min) {}

    public static function count(?string $text): int
    {
        return count(preg_split('/[\s\x{060C}\x{06D4},.!?؛]+/u', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $words = self::count(is_string($value) ? $value : '');
        if ($words < $this->min) {
            $fail(__('db.Please explain your problem in detail: at least :min words (you wrote :count).', ['min' => $this->min, 'count' => $words]));
        }
    }
}
