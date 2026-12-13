<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Film;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Film
 */
final class AdminFilmResource extends JsonResource
{
    private bool $detail = false;

    public function __construct(Film $resource)
    {
        parent::__construct($resource);
    }

    public static function detail(Film $film): self
    {
        $resource = new self($film);
        $resource->detail = true;

        return $resource;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Film $film */
        $film = $this->resource;
        $poster = is_string($film->poster_path) ? basename($film->poster_path) : null;

        $payload = [
            'slug' => $film->slug,
            'title' => $film->title,
            'duration_minutes' => $film->duration_minutes,
            'age_rating' => $film->age_rating->value,
            'release_date' => $film->release_date->toDateString(),
            'poster' => $poster,
            'poster_url' => $film->poster_path,
            'genres' => $film->genres
                ->map(static fn ($genre): array => ['slug' => $genre->slug, 'name' => $genre->name])
                ->values()
                ->all(),
            'is_deleted' => $film->trashed(),
            'updated_at' => $film->updated_at?->toIso8601String(),
        ];

        $attributes = $film->getAttributes();

        if (array_key_exists('upcoming_showtimes_count', $attributes)) {
            $payload['upcoming_showtimes_count'] = (int) $attributes['upcoming_showtimes_count'];
        }

        if ($this->detail) {
            $payload['synopsis'] = $film->synopsis;
            $payload['trailer_url'] = $film->trailer_url;
        }

        return $payload;
    }
}
