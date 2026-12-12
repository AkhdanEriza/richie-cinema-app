<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class DateRangeLimit implements ValidationRule
{
    public function __construct(
        private readonly ?string $fromDate,
        private readonly ?int $maxDays = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! is_string($this->fromDate)) {
            return;
        }

        $from = DateWib::parse($this->fromDate);
        $to = DateWib::parse($value);

        if ($from === null || $to === null) {
            return;
        }

        if ($to->lt($from)) {
            $fail('validation.custom_rules.date_range_order')->translate();

            return;
        }

        $configuredLimit = config('richie_cinema.report_max_days', 366);
        $limit = $this->maxDays ?? (is_int($configuredLimit) ? $configuredLimit : 366);

        if ($to->gt($from->addDays($limit - 1))) {
            $fail('validation.custom_rules.date_range_max_days')->translate([
                'days' => (string) $limit,
            ]);
        }
    }
}
