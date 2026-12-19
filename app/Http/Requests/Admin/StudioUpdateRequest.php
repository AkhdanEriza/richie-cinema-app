<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Authorization\CinemaScope;
use App\Authorization\ScopedFinder;
use App\Enums\StudioType;
use App\Http\Requests\BaseFormRequest;
use App\Models\Studio;
use App\Models\User;
use Illuminate\Validation\Rule;

final class StudioUpdateRequest extends BaseFormRequest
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
        return ['type'];
    }

    /**
     * @return list<string>
     */
    protected function integerFields(): array
    {
        return ['grid_rows', 'grid_cols'];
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
            'name' => [
                'required',
                'string',
                'max:60',
                Rule::unique('studios', 'name')
                    ->where('cinema_id', $studio->cinema_id)
                    ->ignore($studio->id),
            ],
            'type' => ['required', 'string', Rule::enum(StudioType::class)],
            'grid_rows' => ['required', 'integer', 'min:1', 'max:30'],
            'grid_cols' => ['required', 'integer', 'min:1', 'max:40'],
            'updated_at' => ['required', 'string', 'max:40'],
        ];
    }
}
