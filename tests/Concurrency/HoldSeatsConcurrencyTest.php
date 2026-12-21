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
use Tests\Support\Concurrency\ConcurrencyHarness;

/**
 * @return array{0: Cinema, 1: Showtime, 2: list<string>}
 */
function makeConcurrencyHoldFixture(int $gridRows = 1, int $gridCols = 2): array
{
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create([
        'grid_rows' => $gridRows,
        'grid_cols' => $gridCols,
    ]);

    $seatLabels = [];

    for ($row = 1; $row <= $gridRows; $row++) {
        $rowLabel = chr(ord('A') + $row - 1);

        for ($col = 1; $col <= $gridCols; $col++) {
            Seat::query()->create([
                'studio_id' => $studio->id,
                'row_label' => $rowLabel,
                'number' => $col,
                'grid_row' => $row,
                'grid_col' => $col,
            ]);
            $seatLabels[] = $rowLabel.$col;
        }
    }

    $film = Film::factory()->nowShowing()->create();
    $startsAt = CarbonImmutable::now('UTC')->addHours(4);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
        'price_per_seat' => 45000,
    ]);

    return [$cinema, $showtime, $seatLabels];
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
): array {
    /** @var array{0: string, 1: string} $results */
    $results = ConcurrencyHarness::run([
        static function () use ($firstUserId, $showtimeUlid, $firstLabels): string {
            $user = User::query()->findOrFail($firstUserId);

            try {
                $result = app(HoldSeats::class)->handle($user, $showtimeUlid, $firstLabels);

                return $result->reusedExisting ? 'reused:'.$result->booking->ulid : 'held:'.$result->booking->ulid;
            } catch (SeatUnavailable) {
                return 'seat_unavailable';
            }
        },
        static function () use ($secondUserId, $showtimeUlid, $secondLabels): string {
            $user = User::query()->findOrFail($secondUserId);

            try {
                $result = app(HoldSeats::class)->handle($user, $showtimeUlid, $secondLabels);

                return $result->reusedExisting ? 'reused:'.$result->booking->ulid : 'held:'.$result->booking->ulid;
            } catch (SeatUnavailable) {
                return 'seat_unavailable';
            }
        },
    ]);

    return $results;
}

it('allows exactly one customer to hold the same seat concurrently', function (): void {
    [, $showtime] = makeConcurrencyHoldFixture();
    $firstUser = User::factory()->customer()->create();
    $secondUser = User::factory()->customer()->create();

    $results = runConcurrentHoldSeats(
        $firstUser->id,
        $secondUser->id,
        $showtime->ulid,
        ['A1'],
        ['A1'],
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
    [, $showtime] = makeConcurrencyHoldFixture();
    $firstUser = User::factory()->customer()->create();
    $secondUser = User::factory()->customer()->create();

    $results = runConcurrentHoldSeats(
        $firstUser->id,
        $secondUser->id,
        $showtime->ulid,
        ['A1', 'A2'],
        ['A2', 'A1'],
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
    [, $showtime] = makeConcurrencyHoldFixture();
    $customer = User::factory()->customer()->create();

    $results = runConcurrentHoldSeats(
        $customer->id,
        $customer->id,
        $showtime->ulid,
        ['A1'],
        ['A2'],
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
        ->and(BookingSeat::query()->where('showtime_id', $showtime->id)->where('is_active', 1)->count())->toBe(1)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-ST-09');

it('prevents double-booked seats when 50 customers compete concurrently for 10 seats on one showtime', function (): void {
    [, $showtime, $seatLabels] = makeConcurrencyHoldFixture(gridRows: 2, gridCols: 5);
    $customers = User::factory()->count(50)->customer()->create()->values();
    $showtimeUlid = $showtime->ulid;
    $seatCount = count($seatLabels);

    $tasks = [];

    foreach ($customers as $index => $customer) {
        $userId = $customer->id;

        if ($index < 30) {
            $requestedLabels = [$seatLabels[$index % $seatCount]];
        } else {
            $first = $seatLabels[$index % $seatCount];
            $second = $seatLabels[($index + 1) % $seatCount];
            $requestedLabels = $index % 2 === 1 ? [$second, $first] : [$first, $second];
        }

        $tasks[] = static function () use ($userId, $showtimeUlid, $requestedLabels): string {
            $user = User::query()->findOrFail($userId);

            try {
                $result = app(HoldSeats::class)->handle($user, $showtimeUlid, $requestedLabels);

                return $result->reusedExisting ? 'reused:'.$result->booking->ulid : 'held:'.$result->booking->ulid;
            } catch (SeatUnavailable) {
                return 'seat_unavailable';
            }
        };
    }

    /** @var list<string> $results */
    $results = ConcurrencyHarness::run($tasks);

    $heldCount = 0;
    $unavailableCount = 0;

    foreach ($results as $entry) {
        if (str_starts_with($entry, 'held:')) {
            $heldCount++;
        } elseif ($entry === 'seat_unavailable') {
            $unavailableCount++;
        }
    }

    $activeClaimsQuery = BookingSeat::query()
        ->where('showtime_id', $showtime->id)
        ->where('is_active', 1);
    $activeClaimCount = (clone $activeClaimsQuery)->count();
    $distinctSeatCount = (clone $activeClaimsQuery)->distinct()->count('seat_id');
    $bookingCount = Booking::query()->where('showtime_id', $showtime->id)->count();
    $bookedSeatSum = (int) Booking::query()->where('showtime_id', $showtime->id)->sum('seat_count');

    expect($results)->toHaveCount(50)
        ->and($heldCount)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(10)
        ->and($heldCount + $unavailableCount)->toBe(50)
        ->and($bookingCount)->toBe($heldCount)
        ->and($activeClaimCount)->toBe(10)
        ->and($distinctSeatCount)->toBe($activeClaimCount)
        ->and($activeClaimCount)->toBe($bookedSeatSum)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('PERF-01');
