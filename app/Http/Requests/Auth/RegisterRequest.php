<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Http\Requests\BaseFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;

final class RegisterRequest extends BaseFormRequest
{
    use PasswordValidationRules, ProfileValidationRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    protected function collapseSpacesFields(): array
    {
        return ['name'];
    }

    /**
     * @return list<string>
     */
    protected function emailFields(): array
    {
        return ['email'];
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $email = $this->input('email');
        $name = $this->input('name');

        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules(checkUnique: false),
            'password' => $this->passwordRules(
                is_string($email) ? $email : null,
                is_string($name) ? $name : null,
            ),
        ];
    }
}
