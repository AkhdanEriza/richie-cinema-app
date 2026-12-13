<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\AgeRating;
use App\Http\Requests\BaseFormRequest;
use App\Rules\DateWib;
use App\Rules\PosterChoice;
use App\Rules\Slug;
use App\Rules\TrailerUrl;
use Illuminate\Validation\Rule;

class FilmStoreRequest extends BaseFormRequest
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
        return ['title'];
    }

    /**
     * @return list<string>
     */
    protected function multilineFields(): array
    {
        return ['synopsis'];
    }

    /**
     * @return list<string>
     */
    protected function integerFields(): array
    {
        return ['duration_minutes'];
    }

    /**
     * @return list<string>
     */
    protected function lowercaseFields(): array
    {
        return ['genres.*'];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'synopsis' => ['required', 'string', 'max:5000'],
            'duration_minutes' => ['required', 'integer', 'between:1,240'],
            'age_rating' => ['required', 'string', Rule::enum(AgeRating::class)],
            'release_date' => ['required', 'string', new DateWib],
            'genres' => ['required', 'array', 'min:1', 'max:5'],
            'genres.*' => ['required', 'string', new Slug, 'distinct', Rule::exists('genres', 'slug')],
            'poster' => ['required', 'string', new PosterChoice],
            'trailer_url' => ['nullable', 'string', new TrailerUrl],
        ];
    }
}
