<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use App\Http\Requests\BaseFormRequest;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;

class ProfileUpdateRequest extends BaseFormRequest
{
    use ProfileValidationRules;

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
