<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Http\Requests\BaseFormRequest;
use App\Rules\PersonName;
use App\Rules\Slug;
use Illuminate\Validation\Rule;

final class StaffUpdateRequest extends BaseFormRequest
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
            'role' => ['required', 'string', Rule::in([
                UserRole::SuperAdmin->value,
                UserRole::CinemaAdmin->value,
                UserRole::Validator->value,
            ])],
            'cinema' => [
                'nullable',
                'required_unless:role,'.UserRole::SuperAdmin->value,
                'string',
                new Slug,
                Rule::exists('cinemas', 'slug'),
            ],
            'updated_at' => ['required', 'string', 'max:64'],
        ];
    }
}
