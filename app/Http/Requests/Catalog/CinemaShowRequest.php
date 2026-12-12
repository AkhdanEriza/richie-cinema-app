<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Support\InputNormalizer;
use Illuminate\Foundation\Http\FormRequest;

class CinemaShowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $configuredMaxDays = config('richie_cinema.catalog_max_days_ahead', 30);
        $maxDays = is_int($configuredMaxDays) ? $configuredMaxDays : 30;

        $this->merge([
            'date' => InputNormalizer::catalogDate($this->query('date'), $maxDays),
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
