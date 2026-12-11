<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\StudioType;
use App\Models\Cinema;
use App\Models\Seat;
use App\Models\Studio;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Studio>
 */
class StudioFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ulid' => static fn (): string => strtolower((string) Str::ulid()),
            'cinema_id' => Cinema::factory(),
            'name' => 'Studio '.fake()->unique()->numberBetween(1, 9999),
            'type' => StudioType::Regular->value,
            'grid_rows' => 8,
            'grid_cols' => 13,
        ];
    }

    public function regular(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => StudioType::Regular->value,
            'grid_rows' => 8,
            'grid_cols' => 13,
        ]);
    }

    public function premier(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => StudioType::Premier->value,
            'grid_rows' => 6,
            'grid_cols' => 8,
        ]);
    }

    public function largeScreen(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => StudioType::LargeScreen->value,
            'grid_rows' => 10,
            'grid_cols' => 15,
        ]);
    }

    public function withSeats(): static
    {
        return $this->afterCreating(function (Studio $studio): void {
            $rows = self::buildSeatsPayload($studio);

            if ($rows !== []) {
                Seat::query()->insert($rows);
            }
        });
    }

    /**
     * @return list<array{studio_id: int, row_label: string, number: int, grid_row: int, grid_col: int, is_enabled: bool, created_at: CarbonImmutable, updated_at: CarbonImmutable}>
     */
    public static function buildSeatsPayload(Studio $studio): array
    {
        [$rowCount, $seatsPerRow, $aisleAfter] = match ($studio->type) {
            StudioType::Regular => [8, 12, 6],
            StudioType::Premier => [6, 8, null],
            StudioType::LargeScreen => [10, 14, 7],
        };

        $now = now()->utc();
        $rows = [];

        for ($r = 1; $r <= $rowCount; $r++) {
            $rowLabel = chr(64 + $r);

            for ($num = 1; $num <= $seatsPerRow; $num++) {
                $gridCol = ($aisleAfter !== null && $num > $aisleAfter) ? $num + 1 : $num;

                $rows[] = [
                    'studio_id' => $studio->id,
                    'row_label' => $rowLabel,
                    'number' => $num,
                    'grid_row' => $r,
                    'grid_col' => $gridCol,
                    'is_enabled' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        return $rows;
    }
}
