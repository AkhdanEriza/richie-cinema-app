<?php

declare(strict_types=1);

use App\Actions\Admin\CreateShowtime;
use App\Enums\DayType;
use App\Enums\StudioType;
use App\Exceptions\ShowtimeOverlapException;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\PricingRule;
use App\Models\Showtime;
use App\Models\Studio;
use Carbon\CarbonImmutable;
use Tests\Support\Concurrency\ConcurrencyHarness;

/**
 * @return array{0: string, 1: string}
 */
function runConcurrentShowtimeCreates(
    int $studioId,
    int $filmId,
    string $firstStartsAtUtc,
    string $secondStartsAtUtc,
): array {
    /** @var array{0: string, 1: string} $results */
    $results = ConcurrencyHarness::run([
        static function () use ($studioId, $filmId, $firstStartsAtUtc): string {
            $studio = Studio::query()->findOrFail($studioId);
            $film = Film::query()->findOrFail($filmId);

            try {
                app(CreateShowtime::class)->handle(
                    $studio,
                    $film,
                    CarbonImmutable::parse($firstStartsAtUtc, 'UTC'),
                    45000,
                );

                return 'created';
            } catch (ShowtimeOverlapException) {
                return 'overlap';
            }
        },
        static function () use ($studioId, $filmId, $secondStartsAtUtc): string {
            $studio = Studio::query()->findOrFail($studioId);
            $film = Film::query()->findOrFail($filmId);

            try {
                app(CreateShowtime::class)->handle(
                    $studio,
                    $film,
                    CarbonImmutable::parse($secondStartsAtUtc, 'UTC'),
                    45000,
                );

                return 'created';
            } catch (ShowtimeOverlapException) {
                return 'overlap';
            }
        },
    ]);

    return $results;
}

it('allows exactly one showtime when two parallel requests create identical or gap-overlapping slots', function (
    string $firstStartsAtUtc,
    string $secondStartsAtUtc,
): void {
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->create([
        'duration_minutes' => 120,
        'release_date' => '2026-12-01',
    ]);

    PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekday,
        'price' => 45000,
    ]);
    PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekend,
        'price' => 60000,
    ]);

    $results = runConcurrentShowtimeCreates(
        $studio->id,
        $film->id,
        $firstStartsAtUtc,
        $secondStartsAtUtc,
    );

    sort($results);

    expect($results)->toBe(['created', 'overlap'])
        ->and(Showtime::query()->where('studio_id', $studio->id)->count())->toBe(1);
})->with([
    'identical slot' => ['2026-12-22 07:00:00', '2026-12-22 07:00:00'],
    'within 15-minute cleaning gap' => ['2026-12-22 07:00:00', '2026-12-22 09:10:00'],
])->group('T-AD-13');
