<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class Slug implements ValidationRule
{
    public static function isValid(string $value): bool
    {
        $length = strlen($value);

        return $length >= 1
            && $length <= 160
            && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*\z/', $value) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('validation.custom_rules.slug')->translate();
        }
    }
}
