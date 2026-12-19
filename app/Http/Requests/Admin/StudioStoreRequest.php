<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Authorization\CinemaScope;
use App\Enums\StudioType;
use App\Enums\UserRole;
use App\Http\Requests\BaseFormRequest;
use App\Models\Cinema;
use App\Models\User;
use App\Rules\Slug;
use Illuminate\Validation\Rule;

final class StudioStoreRequest extends BaseFormRequest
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
        return ['cinema', 'type'];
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
    public function rules(): array
    {
        $user = $this->user();
        assert($user instanceof User);

        $rules = [
            'type' => ['required', 'string', Rule::enum(StudioType::class)],
            'grid_rows' => ['required', 'integer', 'min:1', 'max:30'],
            'grid_cols' => ['required', 'integer', 'min:1', 'max:40'],
        ];

        $cinemaId = null;

        if ($user->role === UserRole::SuperAdmin) {
            $rules['cinema'] = ['required', 'string', new Slug, Rule::exists('cinemas', 'slug')];

            $slug = $this->input('cinema');
            if (is_string($slug) && $slug !== '') {
                $foundId = Cinema::query()->where('slug', $slug)->value('id');
                $cinemaId = is_numeric($foundId) ? (int) $foundId : null;
            }
        } else {
            $cinemaId = CinemaScope::for($user)->cinemaId();
        }

        $nameRules = ['required', 'string', 'max:60'];
        if ($cinemaId !== null) {
            $nameRules[] = Rule::unique('studios', 'name')->where('cinema_id', $cinemaId);
        }

        $rules['name'] = $nameRules;

        return $rules;
    }
}
