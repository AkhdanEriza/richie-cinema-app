<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Film;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Film
 */
final class FilmDetailResource extends JsonResource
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
     *     synopsis: string,
     *     trailer_url: string|null,
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var Film $film */
        $film = $this->resource;

        return self::formatFilmDetail($film, $this->forcedStatus);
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
     *     synopsis: string,
     *     trailer_url: string|null,
     * }
     */
    public static function formatFilmDetail(Film $film, ?string $forcedStatus = null): array
    {
        $trailerUrl = is_string($film->trailer_url) && str_starts_with($film->trailer_url, 'https://')
            ? $film->trailer_url
            : null;

        return [
            ...FilmCardResource::formatFilm($film, $forcedStatus),
            'synopsis' => $film->synopsis,
            'trailer_url' => $trailerUrl,
        ];
    }
}
