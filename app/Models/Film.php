<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AgeRating;
use Carbon\CarbonImmutable;
use Database\Factories\FilmFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property string $synopsis
 * @property int $duration_minutes
 * @property AgeRating $age_rating
 * @property CarbonImmutable $release_date
 * @property string|null $poster_path
 * @property string|null $trailer_url
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'slug',
    'title',
    'synopsis',
    'duration_minutes',
    'age_rating',
    'release_date',
    'poster_path',
    'trailer_url',
])]
class Film extends Model
{
    /** @use HasFactory<FilmFactory> */
    use HasFactory, SoftDeletes;

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'age_rating' => AgeRating::class,
            'release_date' => 'immutable_date',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsToMany<Genre, $this>
     */
    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class);
    }

    /**
     * @return HasMany<Showtime, $this>
     */
    public function showtimes(): HasMany
    {
        return $this->hasMany(Showtime::class);
    }
}
