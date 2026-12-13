<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Film;

final class FilmAuditSnapshot
{
    /**
     * @return array<string, mixed>
     */
    public static function of(Film $film): array
    {
        return [
            'title' => $film->title,
            'slug' => $film->slug,
            'duration_minutes' => $film->duration_minutes,
            'age_rating' => $film->age_rating->value,
            'release_date' => $film->release_date->toDateString(),
            'poster_path' => $film->poster_path,
            'trailer_url' => $film->trailer_url,
            'genres' => $film->genres->pluck('slug')->sort()->values()->all(),
        ];
    }
}
