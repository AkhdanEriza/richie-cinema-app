<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Enums\StudioType;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Foundation\Http\FormRequest;

class FilmShowRequest extends FormRequest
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

        $rawCinema = $this->query('cinema');
        $normalizedCinema = null;
        if (is_string($rawCinema)) {
            $candidate = strtolower(trim($rawCinema));
            if (strlen($candidate) <= 160 && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $candidate) === 1) {
                $normalizedCinema = $candidate;
            }
        }

        $rawStudioType = $this->query('studio_type');
        $normalizedStudioType = is_string($rawStudioType)
            ? StudioType::tryFrom(trim($rawStudioType))?->value
            : null;

        $this->merge([
            'date' => $normalizedDate,
            'cinema' => $normalizedCinema,
            'studio_type' => $normalizedStudioType,
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'cinema' => ['nullable', 'string', 'max:160'],
            'studio_type' => ['nullable', 'string', 'in:regular,premier,large_screen'],
        ];
    }
}
