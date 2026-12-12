<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Film;
use App\Models\Genre;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Film
 */
final class FilmCardResource extends JsonResource
{
    public function __construct(
        Film $resource,
        private readonly ?string $forcedStatus = null,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array{
     *     slug: string,
     *     title: string,
     *     poster_url: string|null,
     *     age_rating: string,
     *     duration_minutes: int,
     *     genres: list<array{slug: string, name: string}>,
     *     status: string|null,
     *     release_date: string,
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var Film $film */
        $film = $this->resource;

        return self::formatFilm($film, $this->forcedStatus);
    }

    /**
     * @return array{
     *     slug: string,
     *     title: string,
     *     poster_url: string|null,
     *     age_rating: string,
     *     duration_minutes: int,
     *     genres: list<array{slug: string, name: string}>,
     *     status: string|null,
     *     release_date: string,
     * }
     */
    public static function formatFilm(Film $film, ?string $forcedStatus = null): array
    {
        $posterUrl = is_string($film->poster_path) && str_starts_with($film->poster_path, '/images/posters/')
            ? $film->poster_path
            : null;

        /** @var list<array{slug: string, name: string}> $genres */
        $genres = [];
        if ($film->relationLoaded('genres')) {
            $genres = array_values($film->genres
                ->sortBy('name')
                ->values()
                ->map(static fn (Genre $genre): array => [
                    'slug' => $genre->slug,
                    'name' => $genre->name,
                ])
                ->all());
        }

        return [
            'slug' => $film->slug,
            'title' => $film->title,
            'poster_url' => $posterUrl,
            'age_rating' => $film->age_rating->value,
            'duration_minutes' => $film->duration_minutes,
            'genres' => $genres,
            'status' => $forcedStatus ?? self::resolveStatus($film),
            'release_date' => $film->release_date->toDateString(),
        ];
    }

    public static function resolveStatus(Film $film): ?string
    {
        $attributes = $film->getAttributes();

        if (array_key_exists('catalog_status', $attributes)) {
            $dynamicStatus = $attributes['catalog_status'];
            if (is_string($dynamicStatus) && in_array($dynamicStatus, ['now_showing', 'coming_soon'], true)) {
                return $dynamicStatus;
            }
        }

        if (array_key_exists('has_upcoming_showtimes', $attributes) && $attributes['has_upcoming_showtimes'] !== null) {
            if ((bool) $attributes['has_upcoming_showtimes']) {
                return 'now_showing';
            }

            $todayWib = CarbonImmutable::now('Asia/Jakarta')->toDateString();

            return $film->release_date->toDateString() > $todayWib ? 'coming_soon' : null;
        }

        return null;
    }
}
