<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class TicketValidationInput implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('validation.custom_rules.ticket_validation_input')->translate();

            return;
        }

        $length = strlen($value);

        if ($length < 6 || $length > 64 || (! TicketScan::isValid($value) && ! TicketCode::isValid($value))) {
            $fail('validation.custom_rules.ticket_validation_input')->translate();
        }
    }
}
