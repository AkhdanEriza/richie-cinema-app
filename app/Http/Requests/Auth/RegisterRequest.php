<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Normalizer;

final class RegisterRequest extends FormRequest
{
    use PasswordValidationRules, ProfileValidationRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        $name = $this->input('name');
        if (is_string($name)) {
            $cleaned = preg_replace('/\p{Cc}+/u', '', $name) ?? $name;
            if (class_exists(Normalizer::class)) {
                $normalized = Normalizer::normalize($cleaned, Normalizer::FORM_C);
                if (is_string($normalized)) {
                    $cleaned = $normalized;
                }
            }
            $cleaned = preg_replace('/ {2,}/', ' ', trim($cleaned)) ?? trim($cleaned);
            $merged['name'] = $cleaned === '' ? null : $cleaned;
        }

        $email = $this->input('email');
        if (is_string($email)) {
            $cleanedEmail = preg_replace('/\p{Cc}+/u', '', $email) ?? $email;
            $cleanedEmail = Str::lower(trim($cleanedEmail));
            $merged['email'] = $cleanedEmail === '' ? null : $cleanedEmail;
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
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
