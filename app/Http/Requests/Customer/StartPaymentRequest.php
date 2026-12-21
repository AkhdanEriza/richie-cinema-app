<?php

declare(strict_types=1);

namespace App\Http\Requests\Customer;

use App\Enums\PaymentMethod;
use App\Http\Requests\BaseFormRequest;
use App\Rules\IdempotencyKey;
use Illuminate\Validation\Rule;

final class StartPaymentRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', 'string', Rule::enum(PaymentMethod::class)],
            'idempotency_key' => ['required', 'string', new IdempotencyKey],
        ];
    }
}
