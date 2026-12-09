<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PasswordUpdateRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user();
        $email = $user instanceof User ? $user->email : null;
        $name = $user instanceof User ? $user->name : null;

        return [
            'current_password' => $this->currentPasswordRules(),
            'password' => [
                ...$this->passwordRules($email, $name),
                'different:current_password',
            ],
        ];
    }
}
