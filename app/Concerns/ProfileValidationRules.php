<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Models\User;
use App\Rules\PersonName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

trait ProfileValidationRules
{
    /**
     * Get the validation rules used to validate user profiles.
     *
     * @return array<string, array<int, Unique|ValidationRule|array<mixed>|string>>
     */
    protected function profileRules(?int $userId = null): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($userId),
        ];
    }

    /**
     * Get the validation rules used to validate user names.
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function nameRules(): array
    {
        return ['required', 'string', 'max:120', new PersonName];
    }

    /**
     * Get the validation rules used to validate user emails.
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function emailRules(?int $userId = null, bool $checkUnique = true): array
    {
        $rules = [
            'required',
            'string',
            'lowercase',
            'email:rfc',
            'max:255',
        ];

        if ($checkUnique) {
            $rules[] = $userId === null
                ? Rule::unique(User::class)
                : Rule::unique(User::class)->ignore($userId);
        }

        return $rules;
    }
}
