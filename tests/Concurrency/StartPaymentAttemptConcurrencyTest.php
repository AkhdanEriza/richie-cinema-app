<?php

declare(strict_types=1);

use App\Actions\Payment\StartPaymentAttempt;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\PaymentAttempt;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\Support\Concurrency\ConcurrencyHarness;

beforeEach(function (): void {
    config(['richie_cinema.payment.simulation' => true]);
});

/**
 * @return array{0: User, 1: Booking}
 */
function makeConcurrentPaymentBooking(): array
{
    $cinema = Cinema::factory()->create(['slug' => 'aeon-pay-conc', 'name' => 'AEON Deltamas XXI', 'city' => 'Cikarang']);
    $studio = Studio::factory()->for($cinema)->create(['name' => 'Studio 1', 'grid_rows' => 1, 'grid_cols' => 4]);
    $seat = new Seat([
        'studio_id' => $studio->id,
        'row_label' => 'A',
        'number' => 1,
        'grid_row' => 1,
        'grid_col' => 1,
    ]);
    $seat->is_enabled = true;
    $seat->save();
    $film = Film::factory()->nowShowing()->create(['slug' => 'film-conc-pay']);
    $startsAt = CarbonImmutable::now('UTC')->addHours(6);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
        'price_per_seat' => 45000,
    ]);

    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => CarbonImmutable::now('UTC')->addMinutes(10),
    ]);

    return [$customer, $booking];
}

it('creates exactly one active payment attempt when 8 parallel requests use different idempotency keys', function (): void {
    [$customer, $booking] = makeConcurrentPaymentBooking();

    $customerId = $customer->id;
    $bookingUlid = $booking->ulid;
    $tasks = [];

    for ($i = 0; $i < 8; $i++) {
        $key = (string) Str::uuid();
        $method = $i % 2 === 0 ? PaymentMethod::Qris : PaymentMethod::Ewallet;

        $tasks['worker_'.$i] = static function () use ($customerId, $bookingUlid, $key, $method): string {
            $actor = User::query()->findOrFail($customerId);
            $result = app(StartPaymentAttempt::class)->handle(
                user: $actor,
                bookingUlid: $bookingUlid,
                method: $method,
                idempotencyKey: $key,
            );

            return $result->attempt->ulid;
        };
    }

    /** @var array<string, string> $attemptUlids */
    $attemptUlids = ConcurrencyHarness::run($tasks);

    expect(count(array_unique(array_values($attemptUlids))))->toBe(1)
        ->and(PaymentAttempt::query()->where('booking_id', $booking->id)->count())->toBe(1)
        ->and(PaymentAttempt::query()->where('booking_id', $booking->id)->where('is_active', 1)->count())->toBe(1)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-PY-06');

it('creates exactly one payment attempt when 6 parallel requests share the same idempotency key', function (): void {
    [$customer, $booking] = makeConcurrentPaymentBooking();

    $customerId = $customer->id;
    $bookingUlid = $booking->ulid;
    $sharedKey = (string) Str::uuid();
    $tasks = [];

    for ($i = 0; $i < 6; $i++) {
        $tasks['worker_'.$i] = static function () use ($customerId, $bookingUlid, $sharedKey): string {
            $actor = User::query()->findOrFail($customerId);
            $result = app(StartPaymentAttempt::class)->handle(
                user: $actor,
                bookingUlid: $bookingUlid,
                method: PaymentMethod::VirtualAccount,
                idempotencyKey: $sharedKey,
            );

            return $result->attempt->ulid;
        };
    }

    /** @var array<string, string> $attemptUlids */
    $attemptUlids = ConcurrencyHarness::run($tasks);

    expect(count(array_unique(array_values($attemptUlids))))->toBe(1)
        ->and(PaymentAttempt::query()->where('booking_id', $booking->id)->count())->toBe(1)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-PY-06');
