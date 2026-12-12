<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\InputNormalizer;
use Illuminate\Foundation\Http\FormRequest;

abstract class BaseFormRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    protected const array PASSWORD_FIELDS = [
        'password',
        'password_confirmation',
        'current_password',
    ];

    protected const int MAX_NORMALIZATION_DEPTH = 5;

    protected function prepareForValidation(): void
    {
        /** @var array<array-key, mixed> $input */
        $input = $this->all();
        $normalized = [];

        foreach ($input as $key => $value) {
            $keyString = (string) $key;

            if (in_array($keyString, self::PASSWORD_FIELDS, true)) {
                continue;
            }

            $normalized[$key] = $this->normalizeNode($value, $keyString, 1);
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }

        $this->afterPrepareNormalization();
    }

    protected function afterPrepareNormalization(): void {}

    /**
     * @return list<string>
     */
    protected function multilineFields(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    protected function collapseSpacesFields(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    protected function emailFields(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    protected function lowercaseFields(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    protected function uppercaseFields(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    protected function ticketInputFields(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    protected function integerFields(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    protected function booleanFields(): array
    {
        return [];
    }

    private function normalizeNode(mixed $value, string $path, int $depth): mixed
    {
        if (is_array($value)) {
            if ($depth >= self::MAX_NORMALIZATION_DEPTH) {
                return $value;
            }

            $result = [];

            foreach ($value as $childKey => $childValue) {
                $childKeyString = (string) $childKey;

                if (in_array($childKeyString, self::PASSWORD_FIELDS, true)) {
                    $result[$childKey] = $childValue;

                    continue;
                }

                $segment = is_int($childKey) ? '*' : $childKeyString;
                $result[$childKey] = $this->normalizeNode($childValue, $path.'.'.$segment, $depth + 1);
            }

            return $result;
        }

        if (in_array($path, $this->integerFields(), true)) {
            return InputNormalizer::toInt($value);
        }

        if (in_array($path, $this->booleanFields(), true)) {
            return InputNormalizer::toBool($value);
        }

        if (! is_string($value)) {
            return $value;
        }

        if (in_array($path, $this->emailFields(), true)) {
            return InputNormalizer::email($value);
        }

        if (in_array($path, $this->lowercaseFields(), true)) {
            return InputNormalizer::lowercase($value);
        }

        if (in_array($path, $this->uppercaseFields(), true)) {
            return InputNormalizer::uppercase($value);
        }

        if (in_array($path, $this->ticketInputFields(), true)) {
            return InputNormalizer::ticketInput($value);
        }

        if (in_array($path, $this->multilineFields(), true)) {
            return InputNormalizer::multilineText($value);
        }

        if (in_array($path, $this->collapseSpacesFields(), true)) {
            return InputNormalizer::singleLineText($value);
        }

        return InputNormalizer::text($value);
    }
}
