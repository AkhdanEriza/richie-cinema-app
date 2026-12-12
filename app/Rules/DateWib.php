<?php

declare(strict_types=1);

namespace App\Rules;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class DateWib implements ValidationRule
{
    public static function parse(string $value): ?CarbonImmutable
    {
        if (strlen($value) !== 10 || preg_match('/^\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            return null;
        }

        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Asia/Jakarta');
        } catch (InvalidFormatException) {
            return null;
        }

        if (! $parsed instanceof CarbonImmutable || $parsed->format('Y-m-d') !== $value) {
            return null;
        }

        return $parsed;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || self::parse($value) === null) {
            $fail('validation.custom_rules.date_wib')->translate();
        }
    }
}
