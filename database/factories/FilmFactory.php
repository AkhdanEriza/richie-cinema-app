<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AgeRating;
use App\Models\Film;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Film>
 */
class FilmFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $rawWords = fake()->words(3, true);
        $title = Str::title(is_string($rawWords) ? $rawWords : implode(' ', $rawWords));
        $suffix = strtolower(substr((string) Str::ulid(), -8));

        return [
            'slug' => Str::slug($title).'-'.$suffix,
            'title' => Str::limit($title, 200, ''),
            'synopsis' => fake()->paragraph(2),
            'duration_minutes' => fake()->numberBetween(90, 145),
            'age_rating' => AgeRating::ThirteenPlus->value,
            'release_date' => now('Asia/Jakarta')->subDays(10)->toDateString(),
            'poster_path' => '/images/posters/bayangan-di-ujung-senja.svg',
            'trailer_url' => null,
            'deleted_at' => null,
        ];
    }

    public function nowShowing(): static
    {
        return $this->state(fn (array $attributes): array => [
            'release_date' => now('Asia/Jakarta')->subDays(7)->toDateString(),
        ]);
    }

    public function comingSoon(): static
    {
        return $this->state(fn (array $attributes): array => [
            'release_date' => now('Asia/Jakarta')->addDays(14)->toDateString(),
        ]);
    }

    public function trashed(?DateTimeInterface $deletedAt = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'deleted_at' => $deletedAt ?? now()->utc(),
        ]);
    }
}
