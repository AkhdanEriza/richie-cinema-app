<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class TicketCode implements ValidationRule
{
    public static function isValid(string $value): bool
    {
        return strlen($value) === 10 && preg_match('/^[2-9A-HJKMNP-Z]{10}\z/', $value) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('validation.custom_rules.ticket_code')->translate();
        }
    }
}
