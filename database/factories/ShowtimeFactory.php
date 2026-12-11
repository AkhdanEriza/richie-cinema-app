<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Film;
use App\Models\Showtime;
use App\Models\Studio;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Showtime>
 */
class ShowtimeFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterMaking(function (Showtime $showtime): void {
            if ($showtime->studio_id === 0 || $showtime->getAttributes()['studio_id'] === null) {
                $cinemaId = $showtime->getAttributes()['cinema_id'] ?? null;
                $studio = is_numeric($cinemaId)
                    ? Studio::factory()->create(['cinema_id' => (int) $cinemaId])
                    : Studio::factory()->create();

                $showtime->studio_id = $studio->id;
                $showtime->cinema_id = $studio->cinema_id;
            } elseif (($showtime->getAttributes()['cinema_id'] ?? null) === null) {
                $showtime->cinema_id = (int) Studio::query()
                    ->whereKey($showtime->studio_id)
                    ->value('cinema_id');
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ulid' => static fn (): string => strtolower((string) Str::ulid()),
            'cinema_id' => null,
            'studio_id' => null,
            'film_id' => Film::factory(),
            'starts_at' => static fn (): CarbonImmutable => now()->utc()->addDay()->startOfHour(),
            'ends_at' => static function (array $attributes): CarbonImmutable {
                $startsAt = CarbonImmutable::parse($attributes['starts_at'], 'UTC')->utc();
                $duration = (int) (Film::withTrashed()->whereKey($attributes['film_id'])->value('duration_minutes') ?? 120);

                return $startsAt->addMinutes($duration);
            },
            'price_per_seat' => 45000,
            'deleted_at' => null,
        ];
    }

    public function upcoming(?CarbonImmutable $startsAt = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'starts_at' => ($startsAt ?? now()->utc()->addDay())->utc(),
        ]);
    }

    public function closed(): static
    {
        $closeWindow = (int) config('richie_cinema.booking_close_minutes_before', 10);
        $minutesBeforeStart = max(1, (int) floor($closeWindow / 2));

        return $this->state(fn (array $attributes): array => [
            'starts_at' => now()->utc()->addMinutes($minutesBeforeStart),
        ]);
    }

    public function past(?CarbonImmutable $startsAt = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'starts_at' => ($startsAt ?? now()->utc()->subDay())->utc(),
        ]);
    }

    public function trashed(?DateTimeInterface $deletedAt = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'deleted_at' => $deletedAt ?? now()->utc(),
        ]);
    }
}
