<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Foundation\Http\FormRequest;

class CinemaShowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawDate = $this->query('date');
        $normalizedDate = null;

        if (is_string($rawDate)) {
            $trimmedDate = trim($rawDate);

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmedDate) === 1) {
                try {
                    $parsedDate = CarbonImmutable::createFromFormat('!Y-m-d', $trimmedDate, 'Asia/Jakarta');
                } catch (InvalidFormatException) {
                    $parsedDate = null;
                }

                if ($parsedDate !== null && $parsedDate->format('Y-m-d') === $trimmedDate) {
                    $todayWib = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
                    $maxDays = (int) config('richie_cinema.catalog_max_days_ahead', 30);
                    $maxDate = $todayWib->addDays($maxDays);

                    if ($parsedDate->greaterThanOrEqualTo($todayWib) && $parsedDate->lessThanOrEqualTo($maxDate)) {
                        $normalizedDate = $trimmedDate;
                    }
                }
            }
        }

        $this->merge([
            'date' => $normalizedDate,
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
