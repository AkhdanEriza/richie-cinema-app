<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Http\Requests\BaseFormRequest;
use App\Rules\PersonName;
use App\Rules\Slug;
use Illuminate\Validation\Rule;

final class StaffStoreRequest extends BaseFormRequest
{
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
     * @return list<string>
     */
    protected function lowercaseFields(): array
    {
        return ['role', 'cinema'];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', new PersonName],
            'email' => ['required', 'string', 'lowercase', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', 'string', Rule::in([UserRole::Validator->value, UserRole::CinemaAdmin->value])],
            'cinema' => ['required', 'string', new Slug, Rule::exists('cinemas', 'slug')],
        ];
    }
}
