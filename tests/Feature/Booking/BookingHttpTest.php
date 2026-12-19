<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\SeatState;
use App\Enums\UserRole;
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
use App\Support\RateLimitCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Cache::flush();
});

/**
 * @return array{0: Cinema, 1: Studio, 2: Film, 3: Showtime}
 */
function makeBookingHttpFixture(int $pricePerSeat = 45000): array
{
    $cinema = Cinema::factory()->create(['slug' => 'aeon-deltamas-xxi', 'name' => 'AEON Mall Deltamas XXI', 'city' => 'Cikarang']);
    $studio = Studio::factory()->for($cinema)->create([
        'name' => 'Studio 1',
        'grid_rows' => 2,
        'grid_cols' => 4,
    ]);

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
    }

    $film = Film::factory()->nowShowing()->create(['slug' => 'langit-senja-cikarang']);
    $startsAt = CarbonImmutable::now('UTC')->addHours(5);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
        'price_per_seat' => $pricePerSeat,
    ]);

    return [$cinema, $studio, $film, $showtime];
}

it('holds two seats via HTTP, ignores tampered fields, and renders booking detail with no-store', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makeBookingHttpFixture(pricePerSeat: 50000);
    $customer = User::factory()->customer()->create();
    $otherUser = User::factory()->customer()->create();

    $response = $this->actingAs($customer)
        ->post(route('bookings.store', ['showtime' => $showtime->ulid]), [
            'seats' => ['a2', 'A1'],
            'unit_price' => 1,
            'total_amount' => 1,
            'status' => BookingStatus::Paid->value,
            'user_id' => $otherUser->id,
            'cinema_id' => 999999,
        ]);

    $booking = Booking::query()->firstOrFail();

    $response->assertStatus(303)
        ->assertRedirect(route('bookings.show', ['booking' => $booking->ulid]));

    expect($booking->user_id)->toBe($customer->id)
        ->and($booking->cinema_id)->toBe($cinema->id)
        ->and($booking->status)->toBe(BookingStatus::PendingPayment)
        ->and($booking->unit_price)->toBe(50000)
        ->and($booking->total_amount)->toBe(100000)
        ->and($booking->seat_count)->toBe(2)
        ->and($booking->expires_at->toIso8601String())->toBe($nowUtc->addMinutes(10)->toIso8601String())
        ->and(BookingSeat::query()->where('booking_id', $booking->id)->where('is_active', 1)->count())->toBe(2);

    $detailResponse = $this->actingAs($customer)
        ->get(route('bookings.show', ['booking' => $booking->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/bookings/show')
            ->where('booking.ulid', $booking->ulid)
            ->where('booking.code', $booking->code)
            ->where('booking.status', BookingStatus::PendingPayment->value)
            ->where('booking.total_amount', 100000)
            ->where('booking.seats', ['A1', 'A2'])
            ->where('booking.showtime.ulid', $showtime->ulid)
        );

    expect((string) $detailResponse->headers->get('Cache-Control'))->toContain('no-store');
    expect(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-ST-04', 'T-PY-01', 'T-VL-07');

it('rejects invalid seat payloads with 422 validation errors', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [, , , $showtime] = makeBookingHttpFixture();
    $customer = User::factory()->customer()->create();
    $url = route('bookings.store', ['showtime' => $showtime->ulid]);

    $this->actingAs($customer)->postJson($url, ['seats' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['seats']);

    $this->actingAs($customer)->postJson($url, ['seats' => ['A1', 'A2', 'A3', 'A4', 'B2', 'B3', 'B4']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['seats']);

    $this->actingAs($customer)->postJson($url, ['seats' => ['A1', 'a1']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['seats.0']);

    $this->actingAs($customer)->postJson($url, ['seats' => ['invalid!']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['seats.0']);

    $this->actingAs($customer)->postJson($url, ['seats' => ['Z9']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['seats']);

    $this->actingAs($customer)->postJson($url, ['seats' => ['B1']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['seats']);

    expect(Booking::query()->count())->toBe(0);
})->group('T-ST-05', 'T-ST-06', 'T-VL-06');

it('redirects back with conflict flash when held seats collide fully or partially', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makeBookingHttpFixture();
    $otherCustomer = User::factory()->customer()->create();
    $customer = User::factory()->customer()->create();

    Booking::factory()->for($otherCustomer)->for($showtime)->pendingPayment()->withSeats(['A2'])->create([
        'cinema_id' => $cinema->id,
    ]);

    $this->actingAs($customer)
        ->post(route('bookings.store', ['showtime' => $showtime->ulid]), [
            'seats' => ['A1', 'A2'],
        ])
        ->assertStatus(303)
        ->assertRedirect(route('showtimes.show', ['showtime' => $showtime->ulid]))
        ->assertSessionHasErrors(['seats'])
        ->assertSessionHas('flash.conflicts', ['A2']);

    expect(Booking::query()->where('user_id', $customer->id)->count())->toBe(0)
        ->and(BookingSeat::query()->where('is_active', 1)->count())->toBe(1);
})->group('T-ST-07', 'T-ST-08');

it('redirects to existing pending booking and creates a fresh one after expiry', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makeBookingHttpFixture();
    $customer = User::factory()->customer()->create();

    $existing = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(5),
    ]);

    $this->actingAs($customer)
        ->post(route('bookings.store', ['showtime' => $showtime->ulid]), ['seats' => ['A2']])
        ->assertStatus(303)
        ->assertRedirect(route('bookings.show', ['booking' => $existing->ulid]))
        ->assertSessionHas('flash.info');

    // Travel past expiry and hold again: old booking expires, new booking is created.
    $this->travelTo($nowUtc->addMinutes(6));

    $this->actingAs($customer)
        ->post(route('bookings.store', ['showtime' => $showtime->ulid]), ['seats' => ['A2']])
        ->assertStatus(303);

    $existing->refresh();
    $newBooking = Booking::query()
        ->where('user_id', $customer->id)
        ->where('status', BookingStatus::PendingPayment->value)
        ->firstOrFail();

    expect($existing->status)->toBe(BookingStatus::Expired)
        ->and($newBooking->id)->not->toBe($existing->id);
})->group('T-ST-10', 'T-ST-11');

it('rejects 4th pending booking and closing or deleted showtimes over HTTP', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, $studio, $film, $showtime] = makeBookingHttpFixture();
    $customer = User::factory()->customer()->create();

    for ($i = 1; $i <= 3; $i++) {
        $startsAt = $nowUtc->addHours(10 + ($i * 3));
        $extra = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes(120),
        ]);
        Booking::factory()->for($customer)->for($extra)->pendingPayment()->withSeats(['A1'])->create([
            'cinema_id' => $cinema->id,
            'expires_at' => $nowUtc->addMinutes(8),
        ]);
    }

    $this->actingAs($customer)
        ->post(route('bookings.store', ['showtime' => $showtime->ulid]), ['seats' => ['A1']])
        ->assertStatus(303)
        ->assertRedirect(route('showtimes.show', ['showtime' => $showtime->ulid]))
        ->assertSessionHas('flash.error');

    $freshCustomer = User::factory()->customer()->create();
    $closingShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $nowUtc->addMinutes(9),
        'ends_at' => $nowUtc->addMinutes(129),
    ]);

    $this->actingAs($freshCustomer)
        ->post(route('bookings.store', ['showtime' => $closingShowtime->ulid]), ['seats' => ['A1']])
        ->assertStatus(303)
        ->assertRedirect(route('showtimes.show', ['showtime' => $closingShowtime->ulid]))
        ->assertSessionHas('flash.error', fn (string $msg): bool => str_contains($msg, 'Pemesanan ditutup'));

    $showtime->delete();

    $this->actingAs($freshCustomer)
        ->from(route('showtimes.show', ['showtime' => $showtime->ulid]))
        ->post(route('bookings.store', ['showtime' => $showtime->ulid]), ['seats' => ['A1']])
        ->assertStatus(303)
        ->assertRedirect(route('films.index'))
        ->assertSessionHas('flash.error', fn (string $msg): bool => str_contains($msg, 'Pemesanan ditutup'));
})->group('T-ST-12', 'T-ST-13');

it('redirects guests to login, unverified customers to verification, and forbids staff', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [, , , $showtime] = makeBookingHttpFixture();
    $url = route('bookings.store', ['showtime' => $showtime->ulid]);

    $this->post($url, ['seats' => ['A1']])
        ->assertRedirect(route('login'));

    $unverified = User::factory()->unverified()->create();
    $this->actingAs($unverified)
        ->post($url, ['seats' => ['A1']])
        ->assertRedirect(route('verification.notice'));

    foreach ([UserRole::Validator, UserRole::CinemaAdmin, UserRole::SuperAdmin] as $staffRole) {
        $staff = User::factory()->withRole($staffRole)->withTwoFactor()->create();
        $this->actingAs($staff)
            ->post($url, ['seats' => ['A1']])
            ->assertForbidden();
    }

    expect(Booking::query()->count())->toBe(0);
})->group('T-ST-14', 'T-ST-15');

it('cancels pending booking over HTTP, frees seats on map, expires attempt, and protects ownership', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makeBookingHttpFixture();
    $owner = User::factory()->customer()->create();
    $otherCustomer = User::factory()->customer()->create();
    $unverifiedOwner = User::factory()->unverified()->create();

    $booking = Booking::factory()->for($owner)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
    ]);
    $attempt = PaymentAttempt::factory()->for($booking)->initiated()->create();

    $this->actingAs($otherCustomer)
        ->get(route('bookings.show', ['booking' => $booking->ulid]))
        ->assertNotFound();

    $this->actingAs($otherCustomer)
        ->post(route('bookings.cancel', ['booking' => $booking->ulid]))
        ->assertNotFound();

    $unverifiedBooking = Booking::factory()->for($unverifiedOwner)->for($showtime)->pendingPayment()->withSeats(['A3'])->create([
        'cinema_id' => $cinema->id,
    ]);
    $this->actingAs($unverifiedOwner)
        ->post(route('bookings.cancel', ['booking' => $unverifiedBooking->ulid]))
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($owner)
        ->post(route('bookings.cancel', ['booking' => $booking->ulid]))
        ->assertStatus(303)
        ->assertRedirect(route('bookings.show', ['booking' => $booking->ulid]))
        ->assertSessionHas('flash.success');

    $booking->refresh();
    $attempt->refresh();

    expect($booking->status)->toBe(BookingStatus::Cancelled)
        ->and($attempt->status)->toBe(PaymentStatus::Expired)
        ->and(AuditLog::query()->where('category', AuditCategory::Data->value)->where('event', 'data.booking_cancelled')->where('subject_id', $booking->id)->count())->toBe(1);

    // Seat A1 is immediately available again on the seat map.
    $this->actingAs($otherCustomer)
        ->get(route('showtimes.show', ['showtime' => $showtime->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('seats', function ($seats): bool {
                $byLabel = collect($seats)->keyBy('label');

                return $byLabel['A1']['state'] === SeatState::Available->value;
            })
        );

    // Cancelling again is idempotent.
    $this->actingAs($owner)
        ->post(route('bookings.cancel', ['booking' => $booking->ulid]))
        ->assertStatus(303)
        ->assertSessionHas('flash.success', __('messages.booking.cancelled'));

    // Paid bookings cannot be cancelled.
    $paid = Booking::factory()->for($owner)->for($showtime)->paid($nowUtc)->withSeats(['B2'])->create([
        'cinema_id' => $cinema->id,
    ]);
    $this->actingAs($owner)
        ->post(route('bookings.cancel', ['booking' => $paid->ulid]))
        ->assertStatus(303)
        ->assertRedirect(route('bookings.show', ['booking' => $paid->ulid]))
        ->assertSessionHas('flash.error');

    expect($paid->refresh()->status)->toBe(BookingStatus::Paid);
})->group('T-ST-18', 'T-PY-02', 'T-PY-22', 'T-PY-23', 'T-PY-24', 'T-AZ-24');

it('throttles hold-seats requests at 10/min per user, 30/min per IP, and fails closed when Redis is down', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [, , , $showtime] = makeBookingHttpFixture();
    $customer = User::factory()->customer()->create();
    $url = route('bookings.store', ['showtime' => $showtime->ulid]);

    for ($i = 0; $i < 10; $i++) {
        RateLimiter::hit('hold-seats:hold-seats-user|'.$customer->ulid, 60);
    }

    $userBlocked = $this->actingAs($customer)
        ->withServerVariables(['REMOTE_ADDR' => '10.91.0.1'])
        ->post($url, ['seats' => ['A1']]);
    $userBlocked->assertTooManyRequests();

    $secondCustomer = User::factory()->customer()->create();
    for ($i = 0; $i < 30; $i++) {
        RateLimiter::hit('hold-seats:hold-seats-ip|10.91.0.2', 60);
    }

    $ipBlocked = $this->actingAs($secondCustomer)
        ->withServerVariables(['REMOTE_ADDR' => '10.91.0.2'])
        ->post($url, ['seats' => ['A1']]);
    $ipBlocked->assertTooManyRequests();

    $failingStore = new class implements Store
    {
        public function get($key): never
        {
            throw new RedisException('Connection refused');
        }

        public function many(array $keys): never
        {
            throw new RedisException('Connection refused');
        }

        public function put($key, $value, $seconds): never
        {
            throw new RedisException('Connection refused');
        }

        public function putMany(array $values, $seconds): never
        {
            throw new RedisException('Connection refused');
        }

        public function increment($key, $value = 1): never
        {
            throw new RedisException('Connection refused');
        }

        public function decrement($key, $value = 1): never
        {
            throw new RedisException('Connection refused');
        }

        public function forever($key, $value): never
        {
            throw new RedisException('Connection refused');
        }

        public function touch($key, $seconds): never
        {
            throw new RedisException('Connection refused');
        }

        public function forget($key): never
        {
            throw new RedisException('Connection refused');
        }

        public function flush(): never
        {
            throw new RedisException('Connection refused');
        }

        public function getPrefix(): string
        {
            return 'richie_test_';
        }
    };

    $failingLimiter = new CacheRateLimiter(new Repository($failingStore));
    $this->app->instance(CacheRateLimiter::class, $failingLimiter);
    RateLimiter::swap($failingLimiter);
    RateLimitCatalog::register($this->app);

    $this->actingAs($secondCustomer)
        ->withServerVariables(['REMOTE_ADDR' => '10.91.0.3'])
        ->post($url, ['seats' => ['A1']])
        ->assertStatus(503);
})->group('T-ST-19');
