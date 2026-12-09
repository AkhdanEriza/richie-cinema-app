<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class PasswordNotContainingIdentity implements ValidationRule
{
    public function __construct(
        private readonly ?string $email = null,
        private readonly ?string $name = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $lowerPassword = mb_strtolower($value);
        $fragments = [];

        if (is_string($this->email) && str_contains($this->email, '@')) {
            $localPart = strstr($this->email, '@', true);

            if (is_string($localPart)) {
                $fragments[] = trim($localPart);
            }
        }

        if (is_string($this->name)) {
            $fragments[] = trim($this->name);
        }

        foreach ($fragments as $fragment) {
            if ($fragment !== '' && mb_strlen($fragment) >= 3 && str_contains($lowerPassword, mb_strtolower($fragment))) {
                $fail('Password tidak boleh memuat nama atau bagian alamat email kamu.');

                return;
            }
        }
    }
}
