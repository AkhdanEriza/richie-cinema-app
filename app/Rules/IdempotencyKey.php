<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class IdempotencyKey implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (
            ! is_string($value)
            || strlen($value) < 20
            || strlen($value) > 64
            || preg_match('/^[A-Za-z0-9-]{20,64}\z/', $value) !== 1
        ) {
            $fail('validation.custom_rules.idempotency_key')->translate();
        }
    }
}
