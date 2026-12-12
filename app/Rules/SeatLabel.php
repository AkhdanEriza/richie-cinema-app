<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class SeatLabel implements ValidationRule
{
    public static function isValid(string $value): bool
    {
        return strlen($value) <= 6 && preg_match('/^[A-Z]{1,3}[0-9]{1,3}\z/', $value) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('validation.custom_rules.seat_label')->translate();
        }
    }
}
