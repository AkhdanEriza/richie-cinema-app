<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Rules\PasswordNotContainingIdentity;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;

trait PasswordValidationRules
{
    /**
     * Get the validation rules used to validate passwords.
     *
     * @return array<int, Password|ValidationRule|array<mixed>|string>
     */
    protected function passwordRules(?string $email = null, ?string $name = null, bool $confirmed = true): array
    {
        $rules = ['required', 'string', Password::default()];

        if ($email !== null || $name !== null) {
            $rules[] = new PasswordNotContainingIdentity($email, $name);
        }

        if ($confirmed) {
            $rules[] = 'confirmed';
        }

        return $rules;
    }

    /**
     * Get the validation rules used to validate the current password.
     *
     * @return array<int, Password|ValidationRule|array<mixed>|string>
     */
    protected function currentPasswordRules(): array
    {
        return ['required', 'string', 'current_password'];
    }
}
