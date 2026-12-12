<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Enums\StudioType;
use App\Support\InputNormalizer;
use Illuminate\Foundation\Http\FormRequest;

class FilmShowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $configuredMaxDays = config('richie_cinema.catalog_max_days_ahead', 30);
        $maxDays = is_int($configuredMaxDays) ? $configuredMaxDays : 30;

        $rawStudioType = $this->query('studio_type');

        $this->merge([
            'date' => InputNormalizer::catalogDate($this->query('date'), $maxDays),
            'cinema' => InputNormalizer::validSlug($this->query('cinema')),
            'studio_type' => is_string($rawStudioType)
                ? StudioType::tryFrom(trim($rawStudioType))?->value
                : null,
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
