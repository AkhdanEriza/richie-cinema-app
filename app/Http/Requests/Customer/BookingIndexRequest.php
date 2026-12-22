<?php

declare(strict_types=1);

namespace App\Http\Requests\Customer;

use App\Enums\BookingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class BookingIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawStatus = $this->query('status');
        $normalizedStatus = is_string($rawStatus)
            ? BookingStatus::tryFrom(trim($rawStatus))?->value
            : null;

        $parsedPage = filter_var($this->query('page', 1), FILTER_VALIDATE_INT);
        $normalizedPage = is_int($parsedPage) && $parsedPage >= 1 && $parsedPage <= 10000
            ? $parsedPage
            : 1;

        $this->merge([
            'status' => $normalizedStatus,
            'page' => $normalizedPage,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => [
                'nullable',
                'string',
                Rule::in(array_map(
                    static fn (BookingStatus $status): string => $status->value,
                    BookingStatus::cases(),
                )),
            ],
            'page' => ['required', 'integer', 'min:1', 'max:10000'],
        ];
    }
}
