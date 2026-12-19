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
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * @return array{0: string, 1: string}
 */
function runConcurrentShowtimeCreates(
    int $studioId,
    int $filmId,
    string $firstStartsAtUtc,
    string $secondStartsAtUtc,
    string $expectedDb,
): array {
    $barrierKey = 'test:b7:barrier:'.Str::random(16);
    Redis::del($barrierKey);

    try {
        /** @var array{0: string, 1: string} $results */
        $results = Concurrency::driver('process')->run([
            static function () use ($studioId, $filmId, $firstStartsAtUtc, $barrierKey, $expectedDb): string {
                if (DB::connection()->getDatabaseName() !== $expectedDb) {
                    return 'wrong-db:'.DB::connection()->getDatabaseName();
                }

                $studio = Studio::query()->findOrFail($studioId);
                $film = Film::query()->findOrFail($filmId);

                $arrived = (int) Redis::incr($barrierKey);
                $deadline = microtime(true) + 5.0;
                while ($arrived < 2 && microtime(true) < $deadline) {
                    usleep(2000);
                    $arrived = (int) Redis::get($barrierKey);
                }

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
            static function () use ($studioId, $filmId, $secondStartsAtUtc, $barrierKey, $expectedDb): string {
                if (DB::connection()->getDatabaseName() !== $expectedDb) {
                    return 'wrong-db:'.DB::connection()->getDatabaseName();
                }

                $studio = Studio::query()->findOrFail($studioId);
                $film = Film::query()->findOrFail($filmId);

                $arrived = (int) Redis::incr($barrierKey);
                $deadline = microtime(true) + 5.0;
                while ($arrived < 2 && microtime(true) < $deadline) {
                    usleep(2000);
                    $arrived = (int) Redis::get($barrierKey);
                }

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
    } finally {
        Redis::del($barrierKey);
    }
}

it('allows exactly one showtime when two parallel requests create identical or gap-overlapping slots', function (
    string $firstStartsAtUtc,
    string $secondStartsAtUtc,
): void {
    $expectedDb = (string) DB::connection()->getDatabaseName();
    expect($expectedDb)->toBe('richie_cinema_test');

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
        $expectedDb,
    );

    sort($results);

    expect($results)->toBe(['created', 'overlap'])
        ->and(Showtime::query()->where('studio_id', $studio->id)->count())->toBe(1);
})->with([
    'identical slot' => ['2026-12-22 07:00:00', '2026-12-22 07:00:00'],
    'within 15-minute cleaning gap' => ['2026-12-22 07:00:00', '2026-12-22 09:10:00'],
])->group('T-AD-13');
