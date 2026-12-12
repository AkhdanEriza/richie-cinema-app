<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class Money implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_int($value)) {
            $amount = $value;
        } elseif (is_string($value) && strlen($value) <= 15 && preg_match('/^-?\d+\z/', $value) === 1) {
            $amount = (int) $value;
        } else {
            $fail('validation.custom_rules.money_integer')->translate();

            return;
        }

        $configuredMin = config('richie_cinema.price_min', 1000);
        $configuredMax = config('richie_cinema.price_max', 1000000);
        $min = is_int($configuredMin) ? $configuredMin : 1000;
        $max = is_int($configuredMax) ? $configuredMax : 1000000;

        if ($amount < $min || $amount > $max) {
            $fail('validation.custom_rules.money_range')->translate([
                'min' => number_format($min, 0, ',', '.'),
                'max' => number_format($max, 0, ',', '.'),
            ]);
        }
    }
}
