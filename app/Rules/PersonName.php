<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class PersonName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match("/^[\p{L}\p{M}][\p{L}\p{M} .'-]{0,119}\\z/u", $value) !== 1) {
            $fail('Nama hanya boleh berisi huruf, spasi, titik, apostrof, atau tanda hubung (maksimal 120 karakter).');
        }
    }
}
