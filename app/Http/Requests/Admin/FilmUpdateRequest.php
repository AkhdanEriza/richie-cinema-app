<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

final class FilmUpdateRequest extends FilmStoreRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'updated_at' => ['required', 'string', 'max:40'],
        ];
    }
}
