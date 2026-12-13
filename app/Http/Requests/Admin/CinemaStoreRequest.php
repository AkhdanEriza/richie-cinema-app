<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;
use App\Rules\Slug;
use Illuminate\Validation\Rule;

final class CinemaStoreRequest extends BaseFormRequest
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
     * @return list<string>
     */
    protected function lowercaseFields(): array
    {
        return ['slug'];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'slug' => ['required', 'string', 'max:100', new Slug, Rule::unique('cinemas', 'slug')],
            'name' => ['required', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:80'],
            'address' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9\s-]{6,30}$/'],
        ];
    }
}
