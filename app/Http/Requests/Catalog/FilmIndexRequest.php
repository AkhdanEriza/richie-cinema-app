<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Support\InputNormalizer;
use Illuminate\Foundation\Http\FormRequest;

class FilmIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $cleaned = InputNormalizer::singleLineText($this->query('q'));
        $normalizedQuery = null;

        if ($cleaned !== null) {
            $length = mb_strlen($cleaned);

            if ($length >= 2 && $length <= 60) {
                $normalizedQuery = $cleaned;
            }
        }

        $normalizedGenre = InputNormalizer::validSlug($this->query('genre'));

        $rawStatus = $this->query('status');
        $normalizedStatus = is_string($rawStatus) && in_array($rawStatus, ['now', 'soon'], true)
            ? $rawStatus
            : null;

        $rawSort = $this->query('sort');
        $normalizedSort = is_string($rawSort) && in_array($rawSort, ['release_date', 'title'], true)
            ? $rawSort
            : 'release_date';

        $parsedPage = filter_var($this->query('page', 1), FILTER_VALIDATE_INT);
        $normalizedPage = is_int($parsedPage) && $parsedPage >= 1 && $parsedPage <= 10000
            ? $parsedPage
            : 1;

        $this->merge([
            'q' => $normalizedQuery,
            'genre' => $normalizedGenre,
            'status' => $normalizedStatus,
            'sort' => $normalizedSort,
            'page' => $normalizedPage,
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'min:2', 'max:60'],
            'genre' => ['nullable', 'string', 'max:160'],
            'status' => ['nullable', 'string', 'in:now,soon'],
            'sort' => ['required', 'string', 'in:release_date,title'],
            'page' => ['required', 'integer', 'min:1', 'max:10000'],
        ];
    }
}
