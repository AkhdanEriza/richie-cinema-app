<?php

declare(strict_types=1);

use App\Actions\Booking\HoldSeats;
use App\Exceptions\SeatUnavailable;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * @return array{0: Cinema, 1: Showtime}
 */
function makeConcurrencyHoldFixture(): array
{
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create([
        'grid_rows' => 1,
        'grid_cols' => 2,
    ]);

    foreach ([1, 2] as $col) {
        Seat::query()->create([
            'studio_id' => $studio->id,
            'row_label' => 'A',
            'number' => $col,
            'grid_row' => 1,
            'grid_col' => $col,
        ]);
    }

    $film = Film::factory()->nowShowing()->create();
    $startsAt = CarbonImmutable::now('UTC')->addHours(4);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
        'price_per_seat' => 45000,
    ]);

    return [$cinema, $showtime];
}

/**
 * @param  list<string>  $firstLabels
 * @param  list<string>  $secondLabels
 * @return array{0: string, 1: string}
 */
function runConcurrentHoldSeats(
    int $firstUserId,
    int $secondUserId,
    string $showtimeUlid,
    array $firstLabels,
    array $secondLabels,
    string $expectedDb,
): array {
    $barrierKey = 'test:c2:barrier:'.Str::random(16);
    Redis::del($barrierKey);

    try {
        /** @var array{0: string, 1: string} $results */
        $results = Concurrency::driver('process')->run([
            static function () use ($firstUserId, $showtimeUlid, $firstLabels, $barrierKey, $expectedDb): string {
                if (DB::connection()->getDatabaseName() !== $expectedDb) {
                    return 'wrong-db:'.DB::connection()->getDatabaseName();
                }

                $user = User::query()->findOrFail($firstUserId);

                $arrived = (int) Redis::incr($barrierKey);
                $deadline = microtime(true) + 5.0;
                while ($arrived < 2 && microtime(true) < $deadline) {
                    usleep(2000);
                    $arrived = (int) Redis::get($barrierKey);
                }

                if ($arrived < 2) {
                    throw new RuntimeException('Concurrency barrier timed out before both workers arrived.');
                }

                try {
                    $result = app(HoldSeats::class)->handle($user, $showtimeUlid, $firstLabels);

                    return $result->reusedExisting ? 'reused:'.$result->booking->ulid : 'held:'.$result->booking->ulid;
                } catch (SeatUnavailable) {
                    return 'seat_unavailable';
                }
            },
            static function () use ($secondUserId, $showtimeUlid, $secondLabels, $barrierKey, $expectedDb): string {
                if (DB::connection()->getDatabaseName() !== $expectedDb) {
                    return 'wrong-db:'.DB::connection()->getDatabaseName();
                }

                $user = User::query()->findOrFail($secondUserId);

                $arrived = (int) Redis::incr($barrierKey);
                $deadline = microtime(true) + 5.0;
                while ($arrived < 2 && microtime(true) < $deadline) {
                    usleep(2000);
                    $arrived = (int) Redis::get($barrierKey);
                }

                if ($arrived < 2) {
                    throw new RuntimeException('Concurrency barrier timed out before both workers arrived.');
                }

                try {
                    $result = app(HoldSeats::class)->handle($user, $showtimeUlid, $secondLabels);

                    return $result->reusedExisting ? 'reused:'.$result->booking->ulid : 'held:'.$result->booking->ulid;
                } catch (SeatUnavailable) {
                    return 'seat_unavailable';
                }
            },
        ]);

        return $results;
    } finally {
        Redis::del($barrierKey);
    }
}

it('allows exactly one customer to hold the same seat concurrently', function (): void {
    $expectedDb = (string) DB::connection()->getDatabaseName();
    expect($expectedDb)->toBe('richie_cinema_test');

    [, $showtime] = makeConcurrencyHoldFixture();
    $firstUser = User::factory()->customer()->create();
    $secondUser = User::factory()->customer()->create();

    $results = runConcurrentHoldSeats(
        $firstUser->id,
        $secondUser->id,
        $showtime->ulid,
        ['A1'],
        ['A1'],
        $expectedDb,
    );

    $outcomes = array_map(
        static fn (string $entry): string => str_starts_with($entry, 'held:') ? 'held' : $entry,
        $results,
    );
    sort($outcomes);

    expect($outcomes)->toBe(['held', 'seat_unavailable'])
        ->and(Booking::query()->where('showtime_id', $showtime->id)->count())->toBe(1)
        ->and(BookingSeat::query()->where('showtime_id', $showtime->id)->where('is_active', 1)->count())->toBe(1)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-ST-09');

it('prevents deadlocks and partial locks when two customers request overlapping seats in opposite order', function (): void {
    $expectedDb = (string) DB::connection()->getDatabaseName();
    expect($expectedDb)->toBe('richie_cinema_test');

    [, $showtime] = makeConcurrencyHoldFixture();
    $firstUser = User::factory()->customer()->create();
    $secondUser = User::factory()->customer()->create();

    $results = runConcurrentHoldSeats(
        $firstUser->id,
        $secondUser->id,
        $showtime->ulid,
        ['A1', 'A2'],
        ['A2', 'A1'],
        $expectedDb,
    );

    $outcomes = array_map(
        static fn (string $entry): string => str_starts_with($entry, 'held:') ? 'held' : $entry,
        $results,
    );
    sort($outcomes);

    expect($outcomes)->toBe(['held', 'seat_unavailable'])
        ->and(Booking::query()->where('showtime_id', $showtime->id)->count())->toBe(1)
        ->and(BookingSeat::query()->where('showtime_id', $showtime->id)->where('is_active', 1)->count())->toBe(2)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-ST-09');

it('reuses a single booking when the same customer submits two parallel hold requests', function (): void {
    $expectedDb = (string) DB::connection()->getDatabaseName();
    expect($expectedDb)->toBe('richie_cinema_test');

    [, $showtime] = makeConcurrencyHoldFixture();
    $customer = User::factory()->customer()->create();

    $results = runConcurrentHoldSeats(
        $customer->id,
        $customer->id,
        $showtime->ulid,
        ['A1'],
        ['A2'],
        $expectedDb,
    );

    $ulids = array_map(
        static fn (string $entry): string => explode(':', $entry, 2)[1] ?? '',
        $results,
    );
    $statuses = array_map(
        static fn (string $entry): string => explode(':', $entry, 2)[0],
        $results,
    );
    sort($statuses);

    expect($statuses)->toBe(['held', 'reused'])
        ->and($ulids[0])->not->toBe('')
        ->and($ulids[0])->toBe($ulids[1])
        ->and(Booking::query()->where('user_id', $customer->id)->where('showtime_id', $showtime->id)->count())->toBe(1)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-ST-09');
