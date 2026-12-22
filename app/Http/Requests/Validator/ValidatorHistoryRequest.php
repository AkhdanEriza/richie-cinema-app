<?php

declare(strict_types=1);

namespace App\Http\Requests\Validator;

use App\Enums\TicketValidationOutcome;
use App\Rules\DateWib;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ValidatorHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawDate = $this->query('date');
        $normalizedDate = is_string($rawDate) && DateWib::parse(trim($rawDate)) !== null
            ? trim($rawDate)
            : null;

        $rawOutcome = $this->query('outcome');
        $normalizedOutcome = is_string($rawOutcome)
            ? TicketValidationOutcome::tryFrom(trim($rawOutcome))?->value
            : null;

        $parsedPage = filter_var($this->query('page', 1), FILTER_VALIDATE_INT);
        $normalizedPage = is_int($parsedPage) && $parsedPage >= 1 && $parsedPage <= 10000
            ? $parsedPage
            : 1;

        $this->merge([
            'date' => $normalizedDate,
            'outcome' => $normalizedOutcome,
            'page' => $normalizedPage,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'string', new DateWib],
            'outcome' => [
                'nullable',
                'string',
                Rule::in(array_map(
                    static fn (TicketValidationOutcome $outcome): string => $outcome->value,
                    TicketValidationOutcome::cases(),
                )),
            ],
            'page' => ['required', 'integer', 'min:1', 'max:10000'],
        ];
    }
}
