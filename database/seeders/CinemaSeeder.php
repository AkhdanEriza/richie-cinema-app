<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DayType;
use App\Enums\StudioType;
use App\Models\Cinema;
use App\Models\PricingRule;
use App\Models\Seat;
use App\Models\Studio;
use Database\Factories\StudioFactory;
use Illuminate\Database\Seeder;

class CinemaSeeder extends Seeder
{
    /**
     * @return list<array{
     *     slug: string,
     *     name: string,
     *     city: string,
     *     address: string,
     *     phone: string,
     *     studios: list<array{name: string, type: StudioType}>,
     *     pricing: array<string, array{weekday: int, weekend: int}>,
     * }>
     */
    private static function cinemas(): array
    {
        return [
            [
                'slug' => 'aeon-deltamas-xxi',
                'name' => 'AEON Mall Deltamas XXI',
                'city' => 'Cikarang Pusat',
                'address' => 'Kawasan Kota Deltamas, Jl. Ganesha Boulevard, Cikarang Pusat',
                'phone' => '021-5550101',
                'studios' => [
                    ['name' => 'Studio 1', 'type' => StudioType::Regular],
                    ['name' => 'Studio 2', 'type' => StudioType::Regular],
                    ['name' => 'Studio 3', 'type' => StudioType::Regular],
                    ['name' => 'Studio 4', 'type' => StudioType::Premier],
                ],
                'pricing' => [
                    StudioType::Regular->value => ['weekday' => 45000, 'weekend' => 55000],
                    StudioType::Premier->value => ['weekday' => 85000, 'weekend' => 100000],
                ],
            ],
            [
                'slug' => 'cgv-living-plaza-jababeka',
                'name' => 'CGV Living Plaza Jababeka',
                'city' => 'Cikarang Utara',
                'address' => 'Kawasan Industri Jababeka, Jl. Niaga Raya, Cikarang Utara',
                'phone' => '021-5550202',
                'studios' => [
                    ['name' => 'Studio 1', 'type' => StudioType::Regular],
                    ['name' => 'Studio 2', 'type' => StudioType::Regular],
                    ['name' => 'Studio 3', 'type' => StudioType::LargeScreen],
                ],
                'pricing' => [
                    StudioType::Regular->value => ['weekday' => 40000, 'weekend' => 50000],
                    StudioType::LargeScreen->value => ['weekday' => 70000, 'weekend' => 85000],
                ],
            ],
            [
                'slug' => 'cinepolis-lippo-cikarang',
                'name' => 'Cinépolis Mall Lippo Cikarang',
                'city' => 'Cikarang Selatan',
                'address' => 'Kawasan Lippo Cikarang, Jl. MH Thamrin, Cikarang Selatan',
                'phone' => '021-5550303',
                'studios' => [
                    ['name' => 'Studio 1', 'type' => StudioType::Regular],
                    ['name' => 'Studio 2', 'type' => StudioType::Regular],
                    ['name' => 'Studio 3', 'type' => StudioType::Premier],
                ],
                'pricing' => [
                    StudioType::Regular->value => ['weekday' => 38000, 'weekend' => 48000],
                    StudioType::Premier->value => ['weekday' => 80000, 'weekend' => 95000],
                ],
            ],
        ];
    }

    public function run(): void
    {
        foreach (self::cinemas() as $entry) {
            $cinema = Cinema::query()->updateOrCreate(
                ['slug' => $entry['slug']],
                [
                    'name' => $entry['name'],
                    'city' => $entry['city'],
                    'address' => $entry['address'],
                    'phone' => $entry['phone'],
                ],
            );

            foreach ($entry['studios'] as $studioSpec) {
                [$gridRows, $gridCols] = match ($studioSpec['type']) {
                    StudioType::Regular => [8, 13],
                    StudioType::Premier => [6, 8],
                    StudioType::LargeScreen => [10, 15],
                };

                $studio = Studio::query()->updateOrCreate(
                    [
                        'cinema_id' => $cinema->id,
                        'name' => $studioSpec['name'],
                    ],
                    [
                        'type' => $studioSpec['type']->value,
                        'grid_rows' => $gridRows,
                        'grid_cols' => $gridCols,
                    ],
                );

                $seats = StudioFactory::buildSeatsPayload($studio);
                Seat::query()->upsert(
                    $seats,
                    ['studio_id', 'row_label', 'number'],
                    ['grid_row', 'grid_col', 'updated_at'],
                );
            }

            foreach ($entry['pricing'] as $studioType => $prices) {
                PricingRule::query()->updateOrCreate(
                    [
                        'cinema_id' => $cinema->id,
                        'studio_type' => $studioType,
                        'day_type' => DayType::Weekday->value,
                    ],
                    ['price' => $prices['weekday']],
                );

                PricingRule::query()->updateOrCreate(
                    [
                        'cinema_id' => $cinema->id,
                        'studio_type' => $studioType,
                        'day_type' => DayType::Weekend->value,
                    ],
                    ['price' => $prices['weekend']],
                );
            }
        }
    }
}
