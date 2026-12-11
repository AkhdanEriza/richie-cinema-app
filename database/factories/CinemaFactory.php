<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Cinema;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Cinema>
 */
class CinemaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $suffix = strtolower((string) Str::ulid());
        $name = 'Bioskop '.fake()->city();

        return [
            'slug' => Str::slug($name).'-'.substr($suffix, -8),
            'name' => Str::limit($name, 120, ''),
            'city' => Str::limit(fake()->city(), 80, ''),
            'address' => Str::limit(fake()->streetAddress(), 255, ''),
            'phone' => '021-555'.fake()->numerify('####'),
            'is_enabled' => true,
        ];
    }

    public function disabled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_enabled' => false,
        ]);
    }
}
