<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Normalizer;

class FilmIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawQuery = $this->query('q');
        $normalizedQuery = null;
        if (is_string($rawQuery)) {
            $cleaned = preg_replace('/\p{Cc}+/u', '', trim($rawQuery)) ?? '';
            $cleaned = preg_replace('/\s+/u', ' ', $cleaned) ?? '';
            if (class_exists(Normalizer::class)) {
                $nfc = Normalizer::normalize($cleaned, Normalizer::FORM_C);
                if (is_string($nfc)) {
                    $cleaned = $nfc;
                }
            }

            $length = mb_strlen($cleaned);
            if ($length >= 2 && $length <= 60) {
                $normalizedQuery = $cleaned;
            }
        }

        $rawGenre = $this->query('genre');
        $normalizedGenre = null;
        if (is_string($rawGenre)) {
            $candidate = strtolower(trim($rawGenre));
            if (strlen($candidate) <= 160 && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $candidate) === 1) {
                $normalizedGenre = $candidate;
            }
        }

        $rawStatus = $this->query('status');
        $normalizedStatus = is_string($rawStatus) && in_array($rawStatus, ['now', 'soon'], true)
            ? $rawStatus
            : null;

        $rawSort = $this->query('sort');
        $normalizedSort = is_string($rawSort) && in_array($rawSort, ['release_date', 'title'], true)
            ? $rawSort
            : 'release_date';

        $rawPage = $this->query('page', 1);
        $parsedPage = filter_var($rawPage, FILTER_VALIDATE_INT);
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
