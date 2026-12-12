<?php

declare(strict_types=1);

namespace App\Rules;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class DateTimeWib implements ValidationRule
{
    public function __construct(
        private readonly bool $notInPast = false,
        private readonly ?int $maxDaysAhead = null,
        private readonly ?CarbonImmutable $notBeforeDate = null,
    ) {}

    public static function parseToWib(string $value): ?CarbonImmutable
    {
        if (strlen($value) !== 16 || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}\z/', $value) !== 1) {
            return null;
        }

        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $value, 'Asia/Jakarta');
        } catch (InvalidFormatException) {
            return null;
        }

        if (! $parsed instanceof CarbonImmutable || $parsed->format('Y-m-d\TH:i') !== $value) {
            return null;
        }

        return $parsed;
    }

    public static function parseToUtc(string $value): ?CarbonImmutable
    {
        return self::parseToWib($value)?->utc();
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('validation.custom_rules.datetime_wib')->translate();

            return;
        }

        $parsedWib = self::parseToWib($value);

        if ($parsedWib === null) {
            $fail('validation.custom_rules.datetime_wib')->translate();

            return;
        }

        $nowWib = CarbonImmutable::now('Asia/Jakarta');

        if ($this->notInPast && $parsedWib->lt($nowWib)) {
            $fail('validation.custom_rules.datetime_wib_past')->translate();

            return;
        }

        if ($this->maxDaysAhead !== null && $parsedWib->gt($nowWib->addDays($this->maxDaysAhead))) {
            $fail('validation.custom_rules.datetime_wib_max_days')->translate([
                'days' => (string) $this->maxDaysAhead,
            ]);

            return;
        }

        if ($this->notBeforeDate !== null && $parsedWib->toDateString() < $this->notBeforeDate->toDateString()) {
            $fail('validation.custom_rules.datetime_wib_before_release')->translate();
        }
    }
}
