<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class ResendVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $cleaned = preg_replace('/\p{Cc}+/u', '', $email) ?? $email;
            $cleaned = Str::lower(trim($cleaned));
            $this->merge(['email' => $cleaned === '' ? null : $cleaned]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->user() !== null) {
            return [];
        }

        return [
            'email' => ['required', 'string', 'lowercase', 'email:rfc', 'max:255'],
        ];
    }
}
