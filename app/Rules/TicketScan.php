<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class TicketScan implements ValidationRule
{
    public static function isValid(string $value): bool
    {
        return strlen($value) === 36 && preg_match('/^RC1\.[A-Z2-7]{32}\z/', $value) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('validation.custom_rules.ticket_scan')->translate();
        }
    }
}
