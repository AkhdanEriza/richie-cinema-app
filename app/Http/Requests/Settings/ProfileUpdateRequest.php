<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Normalizer;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $rawName = $this->input('name');

        if (is_string($rawName)) {
            $cleanedName = preg_replace('/\p{Cc}+/u', '', $rawName);
            $collapsedName = preg_replace('/\s+/u', ' ', trim(is_string($cleanedName) ? $cleanedName : $rawName));
            $normalizedName = is_string($collapsedName) ? $collapsedName : trim($rawName);

            if (class_exists(Normalizer::class)) {
                $nfc = Normalizer::normalize($normalizedName, Normalizer::FORM_C);

                if (is_string($nfc)) {
                    $normalizedName = $nfc;
                }
            }

            $this->merge(['name' => $normalizedName !== '' ? $normalizedName : null]);
        }

        $rawEmail = $this->input('email');

        if (is_string($rawEmail)) {
            $cleanedEmail = preg_replace('/\p{Cc}+/u', '', $rawEmail);
            $normalizedEmail = Str::lower(trim(is_string($cleanedEmail) ? $cleanedEmail : $rawEmail));

            $this->merge(['email' => $normalizedEmail !== '' ? $normalizedEmail : null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user();
        assert($user instanceof User);

        return $this->profileRules($user->id);
    }
}
