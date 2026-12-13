<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AgeRating;
use App\Models\Genre;
use App\Rules\PosterChoice;

final class GetFilmFormOptions
{
    /**
     * @return array{
     *     genres: list<array{slug: string, name: string}>,
     *     posters: list<array{file: string, url: string}>,
     *     age_ratings: list<string>,
     * }
     */
    public function handle(): array
    {
        return [
            'genres' => array_values(
                Genre::query()
                    ->orderBy('name')
                    ->get(['slug', 'name'])
                    ->map(static fn (Genre $genre): array => ['slug' => $genre->slug, 'name' => $genre->name])
                    ->all(),
            ),
            'posters' => array_map(
                static fn (string $file): array => ['file' => $file, 'url' => PosterChoice::toPublicPath($file)],
                PosterChoice::availableFiles(),
            ),
            'age_ratings' => array_map(
                static fn (AgeRating $rating): string => $rating->value,
                AgeRating::cases(),
            ),
        ];
    }
}
