<?php

declare(strict_types=1);

namespace App\Http\Requests\Validator;

use App\Http\Requests\BaseFormRequest;
use App\Rules\TicketValidationInput;

final class ValidateTicketRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    protected function ticketInputFields(): array
    {
        return ['value'];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'value' => ['required', 'string', 'min:6', 'max:64', new TicketValidationInput],
        ];
    }
}
