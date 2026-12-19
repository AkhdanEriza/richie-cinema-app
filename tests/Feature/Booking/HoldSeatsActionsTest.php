<?php

declare(strict_types=1);

use App\Actions\Booking\CancelBooking;
use App\Actions\Booking\GetCustomerBooking;
use App\Actions\Booking\HoldSeats;
use App\Enums\AuditCategory;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\CannotCancelPaidBooking;
use App\Exceptions\PendingBookingLimitReached;
use App\Exceptions\SeatUnavailable;
use App\Exceptions\ShowtimeBookingClosed;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\PaymentAttempt;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;

/**
 * @return array{0: Cinema, 1: Studio, 2: Film, 3: Showtime, 4: array<string, Seat>}
 */
function makeHoldSeatsFixture(int $pricePerSeat = 45000, int $hoursAhead = 5): array
{
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create([
        'grid_rows' => 2,
        'grid_cols' => 4,
    ]);

    $seats = [];
    $coords = [
        ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => true],
        ['row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 2, 'is_enabled' => true],
        ['row_label' => 'A', 'number' => 3, 'grid_row' => 1, 'grid_col' => 3, 'is_enabled' => true],
        ['row_label' => 'A', 'number' => 4, 'grid_row' => 1, 'grid_col' => 4, 'is_enabled' => true],
        ['row_label' => 'B', 'number' => 1, 'grid_row' => 2, 'grid_col' => 1, 'is_enabled' => false],
        ['row_label' => 'B', 'number' => 2, 'grid_row' => 2, 'grid_col' => 2, 'is_enabled' => true],
        ['row_label' => 'B', 'number' => 3, 'grid_row' => 2, 'grid_col' => 3, 'is_enabled' => true],
        ['row_label' => 'B', 'number' => 4, 'grid_row' => 2, 'grid_col' => 4, 'is_enabled' => true],
    ];

    foreach ($coords as $coord) {
        $seat = new Seat([
            'studio_id' => $studio->id,
            'row_label' => $coord['row_label'],
            'number' => $coord['number'],
            'grid_row' => $coord['grid_row'],
            'grid_col' => $coord['grid_col'],
        ]);
        $seat->is_enabled = $coord['is_enabled'];
        $seat->save();
        $seats[$coord['row_label'].$coord['number']] = $seat;
    }

    $film = Film::factory()->nowShowing()->create();
    $startsAt = CarbonImmutable::now('UTC')->addHours($hoursAhead);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
        'price_per_seat' => $pricePerSeat,
    ]);

    return [$cinema, $studio, $film, $showtime, $seats];
}

/**
 * @param  array<mixed>  $data
 * @param  list<string>  $forbiddenKeys
 * @return list<string>
 */
function findBookingResourceForbiddenKeys(array $data, array $forbiddenKeys, string $prefix = ''): array
{
    $found = [];

    foreach ($data as $key => $value) {
        $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";

        if (is_string($key) && in_array($key, $forbiddenKeys, true)) {
            $found[] = $path;
        }

        if (is_array($value)) {
            $found = [...$found, ...findBookingResourceForbiddenKeys($value, $forbiddenKeys, $path)];
        }
    }

    return $found;
}

it('holds two available seats with snapshot pricing, expiry, active claims, and audit log', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makeHoldSeatsFixture(pricePerSeat: 55000);
    $customer = User::factory()->customer()->create();

    $result = app(HoldSeats::class)->handle($customer, $showtime->ulid, ['a2', 'A1']);
    $booking = $result->booking;

    $claims = BookingSeat::query()->where('booking_id', $booking->id)->orderBy('seat_id')->get();
    $expectedExpiry = $nowUtc->addMinutes((int) config('richie_cinema.seat_hold_minutes', 10));

    expect($result->reusedExisting)->toBeFalse()
        ->and($booking->status)->toBe(BookingStatus::PendingPayment)
        ->and($booking->is_pending)->toBe(1)
        ->and($booking->cinema_id)->toBe($cinema->id)
        ->and($booking->seat_count)->toBe(2)
        ->and($booking->unit_price)->toBe(55000)
        ->and($booking->total_amount)->toBe(110000)
        ->and($booking->expires_at->toIso8601String())->toBe($expectedExpiry->toIso8601String())
        ->and($claims)->toHaveCount(2)
        ->and($claims->every(fn (BookingSeat $claim): bool => $claim->is_active === 1 && $claim->released_at === null && $claim->expires_at?->toIso8601String() === $expectedExpiry->toIso8601String()))->toBeTrue();

    $audit = AuditLog::query()
        ->where('event', 'data.booking_created')
        ->where('subject_id', $booking->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Data)
        ->and($audit?->metadata['seats'] ?? null)->toBe(['A1', 'A2']);

    expect(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-ST-04');

it('rejects more than max seats, duplicates, invalid labels, and disabled seats', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [, , , $showtime] = makeHoldSeatsFixture();
    $customer = User::factory()->customer()->create();
    $holdSeats = app(HoldSeats::class);

    expect(fn () => $holdSeats->handle($customer, $showtime->ulid, ['A1', 'A2', 'A3', 'A4', 'B2', 'B3', 'B4']))
        ->toThrow(ValidationException::class);

    expect(fn () => $holdSeats->handle($customer, $showtime->ulid, ['A1', 'a1']))
        ->toThrow(ValidationException::class);

    expect(fn () => $holdSeats->handle($customer, $showtime->ulid, ['Z9']))
        ->toThrow(ValidationException::class);

    expect(fn () => $holdSeats->handle($customer, $showtime->ulid, ['B1']))
        ->toThrow(ValidationException::class);

    expect(Booking::query()->count())->toBe(0)
        ->and(BookingSeat::query()->count())->toBe(0);
})->group('T-ST-05', 'T-ST-06');

it('fails all-or-nothing when requested seats are already claimed or partially conflict', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makeHoldSeatsFixture();
    $otherCustomer = User::factory()->customer()->create();
    $customer = User::factory()->customer()->create();

    Booking::factory()->for($otherCustomer)->for($showtime)->pendingPayment()->withSeats(['A2'])->create([
        'cinema_id' => $cinema->id,
    ]);

    try {
        app(HoldSeats::class)->handle($customer, $showtime->ulid, ['A2']);
        test()->fail('Expected SeatUnavailable exception for taken seat.');
    } catch (SeatUnavailable $exception) {
        expect($exception->conflicts)->toBe(['A2']);
    }

    try {
        app(HoldSeats::class)->handle($customer, $showtime->ulid, ['A1', 'A2']);
        test()->fail('Expected SeatUnavailable exception for partial conflict.');
    } catch (SeatUnavailable $exception) {
        expect($exception->conflicts)->toBe(['A2']);
    }

    expect(Booking::query()->where('user_id', $customer->id)->count())->toBe(0)
        ->and(BookingSeat::query()->where('is_active', 1)->count())->toBe(1);
})->group('T-ST-07', 'T-ST-08');

it('reuses own active pending booking on repeated hold for the same showtime', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [, , , $showtime] = makeHoldSeatsFixture();
    $customer = User::factory()->customer()->create();
    $holdSeats = app(HoldSeats::class);

    $first = $holdSeats->handle($customer, $showtime->ulid, ['A1']);
    $second = $holdSeats->handle($customer, $showtime->ulid, ['A3']);

    expect($first->reusedExisting)->toBeFalse()
        ->and($second->reusedExisting)->toBeTrue()
        ->and($second->booking->id)->toBe($first->booking->id)
        ->and(Booking::query()->where('user_id', $customer->id)->count())->toBe(1);
})->group('T-ST-10');

it('lazily expires own and other users expired claims before creating a new booking', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makeHoldSeatsFixture();
    $customer = User::factory()->customer()->create();
    $otherCustomer = User::factory()->customer()->create();

    $ownExpired = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->subMinute(),
    ]);
    BookingSeat::query()->where('booking_id', $ownExpired->id)->update(['expires_at' => $nowUtc->subMinute()]);

    $otherExpired = Booking::factory()->for($otherCustomer)->for($showtime)->pendingPayment()->withSeats(['A2'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->subMinute(),
    ]);
    BookingSeat::query()->where('booking_id', $otherExpired->id)->update(['expires_at' => $nowUtc->subMinute()]);

    $result = app(HoldSeats::class)->handle($customer, $showtime->ulid, ['A1', 'A2']);

    $ownExpired->refresh();
    $otherExpired->refresh();

    expect($result->reusedExisting)->toBeFalse()
        ->and($ownExpired->status)->toBe(BookingStatus::Expired)
        ->and($ownExpired->is_pending)->toBeNull()
        ->and($otherExpired->status)->toBe(BookingStatus::Expired)
        ->and($otherExpired->is_pending)->toBeNull()
        ->and(BookingSeat::query()->where('booking_id', $result->booking->id)->where('is_active', 1)->count())->toBe(2);

    expect(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-ST-11');

it('enforces max pending bookings per user while ignoring unswept expired bookings', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, $studio, $film, $targetShowtime] = makeHoldSeatsFixture();
    $customer = User::factory()->customer()->create();

    for ($i = 1; $i <= 3; $i++) {
        $startsAt = $nowUtc->addHours(10 + ($i * 3));
        $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes(120),
        ]);
        Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
            'cinema_id' => $cinema->id,
            'expires_at' => $i === 1 ? $nowUtc->subMinute() : $nowUtc->addMinutes(8),
        ]);
    }

    // One of the three is expired, so holding a 3rd active booking succeeds and lazily expires it.
    $thirdActive = app(HoldSeats::class)->handle($customer, $targetShowtime->ulid, ['A2']);
    expect($thirdActive->reusedExisting)->toBeFalse();

    $fourthStartsAt = $nowUtc->addHours(30);
    $fourthShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $fourthStartsAt,
        'ends_at' => $fourthStartsAt->addMinutes(120),
    ]);

    expect(fn () => app(HoldSeats::class)->handle($customer, $fourthShowtime->ulid, ['A3']))
        ->toThrow(PendingBookingLimitReached::class);
})->group('T-ST-12');

it('rejects holding seats for closing or soft-deleted showtimes', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, $studio, $film, $showtime] = makeHoldSeatsFixture();
    $customer = User::factory()->customer()->create();

    $closingShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $nowUtc->addMinutes(9),
        'ends_at' => $nowUtc->addMinutes(129),
    ]);

    expect(fn () => app(HoldSeats::class)->handle($customer, $closingShowtime->ulid, ['A1']))
        ->toThrow(ShowtimeBookingClosed::class);

    $showtime->delete();

    expect(fn () => app(HoldSeats::class)->handle($customer, $showtime->ulid, ['A1']))
        ->toThrow(ShowtimeBookingClosed::class);

    expect(Booking::query()->count())->toBe(0);
})->group('T-ST-13');

it('cancels pending booking idempotently, releases seats, expires active attempt, and rejects paid booking', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makeHoldSeatsFixture();
    $customer = User::factory()->customer()->create();
    $otherCustomer = User::factory()->customer()->create();

    $pending = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1', 'A2'])->create([
        'cinema_id' => $cinema->id,
    ]);
    $attempt = PaymentAttempt::factory()->for($pending)->initiated()->create();

    $cancelled = app(CancelBooking::class)->handle($customer, $pending->ulid);
    $cancelledAgain = app(CancelBooking::class)->handle($customer, $pending->ulid);

    $claims = BookingSeat::query()->where('booking_id', $pending->id)->get();
    $attempt->refresh();

    expect($cancelled->status)->toBe(BookingStatus::Cancelled)
        ->and($cancelled->is_pending)->toBeNull()
        ->and($cancelled->cancelled_at)->not->toBeNull()
        ->and($cancelledAgain->status)->toBe(BookingStatus::Cancelled)
        ->and($claims->every(fn (BookingSeat $claim): bool => $claim->is_active === null && $claim->released_at !== null))->toBeTrue()
        ->and($attempt->status)->toBe(PaymentStatus::Expired)
        ->and($attempt->is_active)->toBeNull()
        ->and($attempt->failure_reason)->toBe('booking_cancelled')
        ->and(AuditLog::query()->where('event', 'data.booking_cancelled')->where('subject_id', $pending->id)->count())->toBe(1);

    // Released seats can immediately be held by another customer.
    $reheld = app(HoldSeats::class)->handle($otherCustomer, $showtime->ulid, ['A1']);
    expect($reheld->booking->status)->toBe(BookingStatus::PendingPayment);

    $paid = Booking::factory()->for($customer)->for($showtime)->paid($nowUtc)->withSeats(['B2'])->create([
        'cinema_id' => $cinema->id,
    ]);

    expect(fn () => app(CancelBooking::class)->handle($customer, $paid->ulid))
        ->toThrow(CannotCancelPaidBooking::class);

    $paid->refresh();
    expect($paid->status)->toBe(BookingStatus::Paid);
})->group('T-ST-18', 'T-PY-22', 'T-PY-23', 'T-PY-24');

it('lazily expires overdue booking when loaded via GetCustomerBooking and hides internal ids', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makeHoldSeatsFixture();
    $customer = User::factory()->customer()->create();

    $booking = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A2', 'A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->subSecond(),
    ]);

    $payload = app(GetCustomerBooking::class)->handle($booking);

    $forbiddenKeys = [
        'id',
        'user_id',
        'cinema_id',
        'studio_id',
        'film_id',
        'showtime_id',
        'booking_id',
        'seat_id',
        'is_pending',
        'is_active',
        'email',
        'password',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    expect($payload['booking']['status'])->toBe(BookingStatus::Expired->value)
        ->and($payload['booking']['seats'])->toBe(['A1', 'A2'])
        ->and($payload['booking']['expired_at'])->not->toBeNull()
        ->and(findBookingResourceForbiddenKeys($payload, $forbiddenKeys))->toBeEmpty();
})->group('T-FE-15', 'T-ST-16');
