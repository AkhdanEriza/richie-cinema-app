<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\InputNormalizer;
use Illuminate\Validation\Rule;

abstract class ListQueryRequest extends BaseFormRequest
{
    /**
     * @var list<int>
     */
    public const array ALLOWED_PER_PAGE = [10, 20, 50];

    /**
     * @var list<string>
     */
    public const array ALLOWED_DIRECTIONS = ['asc', 'desc'];

    /**
     * @return non-empty-list<string>
     */
    abstract protected function allowedSorts(): array;

    protected function defaultSort(): string
    {
        return $this->allowedSorts()[0];
    }

    protected function defaultDirection(): string
    {
        return 'desc';
    }

    protected function defaultPerPage(): int
    {
        return 20;
    }

    protected function afterPrepareNormalization(): void
    {
        $cleanedQuery = InputNormalizer::singleLineText($this->query('q'));
        $normalizedQuery = null;

        if ($cleanedQuery !== null) {
            $length = mb_strlen($cleanedQuery);

            if ($length >= 2 && $length <= 60) {
                $normalizedQuery = $cleanedQuery;
            }
        }

        $parsedPage = filter_var($this->query('page', 1), FILTER_VALIDATE_INT);
        $normalizedPage = is_int($parsedPage) && $parsedPage >= 1 && $parsedPage <= 10000
            ? $parsedPage
            : 1;

        $parsedPerPage = filter_var($this->query('per_page', $this->defaultPerPage()), FILTER_VALIDATE_INT);
        $normalizedPerPage = is_int($parsedPerPage) && in_array($parsedPerPage, self::ALLOWED_PER_PAGE, true)
            ? $parsedPerPage
            : $this->defaultPerPage();

        $rawSort = $this->query('sort');
        $normalizedSort = is_string($rawSort) && in_array(trim($rawSort), $this->allowedSorts(), true)
            ? trim($rawSort)
            : $this->defaultSort();

        $rawDirection = $this->query('direction');
        $candidateDirection = is_string($rawDirection) ? strtolower(trim($rawDirection)) : '';
        $normalizedDirection = in_array($candidateDirection, self::ALLOWED_DIRECTIONS, true)
            ? $candidateDirection
            : $this->defaultDirection();

        $this->merge([
            'q' => $normalizedQuery,
            'page' => $normalizedPage,
            'per_page' => $normalizedPerPage,
            'sort' => $normalizedSort,
            'direction' => $normalizedDirection,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function listQueryRules(): array
    {
        return [
            'q' => ['nullable', 'string', 'min:2', 'max:60'],
            'page' => ['required', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['required', 'integer', Rule::in(self::ALLOWED_PER_PAGE)],
            'sort' => ['required', 'string', Rule::in($this->allowedSorts())],
            'direction' => ['required', 'string', Rule::in(self::ALLOWED_DIRECTIONS)],
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return $this->listQueryRules();
    }
}
