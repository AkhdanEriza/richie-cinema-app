<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Http\Requests\BaseFormRequest;

final class CinemaUpdateRequest extends BaseFormRequest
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
        return ['name', 'city', 'address'];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'address' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9\s-]{6,30}$/'],
            'updated_at' => ['required', 'string', 'max:40'],
        ];

        if ($this->user()?->role === UserRole::SuperAdmin) {
            $rules['city'] = ['required', 'string', 'max:80'];
        }

        return $rules;
    }
}
