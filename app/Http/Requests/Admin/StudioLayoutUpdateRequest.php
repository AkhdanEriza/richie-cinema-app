<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Authorization\CinemaScope;
use App\Authorization\ScopedFinder;
use App\Http\Requests\BaseFormRequest;
use App\Models\Studio;
use App\Models\User;
use App\Rules\ValidSeatLayout;

final class StudioLayoutUpdateRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    protected function uppercaseFields(): array
    {
        return ['seats.*.row_label'];
    }

    /**
     * @return list<string>
     */
    protected function integerFields(): array
    {
        return ['seats.*.number', 'seats.*.grid_row', 'seats.*.grid_col'];
    }

    /**
     * @return list<string>
     */
    protected function booleanFields(): array
    {
        return ['seats.*.is_enabled'];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(ScopedFinder $finder): array
    {
        $user = $this->user();
        assert($user instanceof User);

        $studioParam = $this->route('studio');
        $studioUlid = is_string($studioParam) ? $studioParam : '';
        $studio = $finder->findByUlid(Studio::class, CinemaScope::for($user), $studioUlid);

        return [
            'seats' => [
                'required',
                'array',
                'min:1',
                'max:400',
                new ValidSeatLayout($studio->grid_rows, $studio->grid_cols, 400),
            ],
            'updated_at' => ['required', 'string', 'max:40'],
        ];
    }
}
