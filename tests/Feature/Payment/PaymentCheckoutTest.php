<?php

declare(strict_types=1);

use App\Actions\Payment\StartPaymentAttempt;
use App\Contracts\PaymentGateway;
use App\Enums\AuditCategory;
use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BookingNotPayable;
use App\Exceptions\SimulationDisabled;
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
use App\Payments\ChargeRequest;
use App\Payments\ChargeResult;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Cache::flush();
    config(['richie_cinema.payment.simulation' => true]);
});

/**
 * @return array{0: Cinema, 1: Studio, 2: Film, 3: Showtime}
 */
function makePaymentFixture(int $pricePerSeat = 45000): array
{
    $cinema = Cinema::factory()->create(['slug' => 'aeon-deltamas-pay', 'name' => 'AEON Mall Deltamas XXI', 'city' => 'Cikarang']);
    $studio = Studio::factory()->for($cinema)->create([
        'name' => 'Studio 1',
        'grid_rows' => 2,
        'grid_cols' => 4,
    ]);

    foreach (range(1, 4) as $number) {
        $seatA = new Seat([
            'studio_id' => $studio->id,
            'row_label' => 'A',
            'number' => $number,
            'grid_row' => 1,
            'grid_col' => $number,
        ]);
        $seatA->is_enabled = true;
        $seatA->save();

        $seatB = new Seat([
            'studio_id' => $studio->id,
            'row_label' => 'B',
            'number' => $number,
            'grid_row' => 2,
            'grid_col' => $number,
        ]);
        $seatB->is_enabled = true;
        $seatB->save();
    }

    $film = Film::factory()->nowShowing()->create(['slug' => 'senja-di-cikarang-pay']);
    $startsAt = CarbonImmutable::now('UTC')->addHours(5);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
        'price_per_seat' => $pricePerSeat,
    ]);

    return [$cinema, $studio, $film, $showtime];
}

it('renders checkout props with server total, payment methods, and active payment', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makePaymentFixture(pricePerSeat: 50000);
    $customer = User::factory()->customer()->create();

    $booking = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1', 'A2'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);

    $response = $this->actingAs($customer)
        ->get(route('bookings.show', ['booking' => $booking->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/bookings/show')
            ->where('booking.total_amount', 100000)
            ->where('payment_methods', ['qris', 'ewallet', 'virtual_account'])
            ->where('active_payment', null)
        );

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');
})->group('T-PY-01');

it('returns 404 when accessing another users checkout, payment store, or simulated gateway', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makePaymentFixture();
    $owner = User::factory()->customer()->create();
    $otherCustomer = User::factory()->customer()->create();

    $booking = Booking::factory()->for($owner)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);
    $attempt = PaymentAttempt::factory()->for($booking)->initiated()->create([
        'gateway_reference' => 'SIM-'.strtoupper((string) Str::ulid()),
    ]);

    $this->actingAs($otherCustomer)
        ->get(route('bookings.show', ['booking' => $booking->ulid]))
        ->assertNotFound();

    $this->actingAs($otherCustomer)
        ->post(route('bookings.payments.store', ['booking' => $booking->ulid]), [
            'method' => PaymentMethod::Qris->value,
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertNotFound();

    $this->actingAs($otherCustomer)
        ->get(route('gateway.simulated.show', ['payment' => $attempt->ulid]))
        ->assertNotFound();
})->group('T-PY-02', 'T-PY-26');

it('starts a payment attempt outside DB transaction and caps expires_at by booking hold deadline', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    $baselineLevel = DB::transactionLevel();
    $observedTransactionLevels = [];
    $this->app->bind(PaymentGateway::class, function () use (&$observedTransactionLevels, $baselineLevel): PaymentGateway {
        return new class($observedTransactionLevels, $baselineLevel) implements PaymentGateway
        {
            /** @param list<int> $levels */
            public function __construct(private array &$levels, private readonly int $baselineLevel) {}

            public function createCharge(ChargeRequest $request): ChargeResult
            {
                $this->levels[] = DB::transactionLevel() - $this->baselineLevel;

                return new ChargeResult(
                    reference: 'SIM-'.strtoupper($request->attemptUlid),
                    redirectUrl: route('gateway.simulated.show', ['payment' => $request->attemptUlid]),
                    expiresAt: $request->expiresAt,
                );
            }

            public function redirectUrlFor(string $attemptUlid, string $gatewayReference): string
            {
                return route('gateway.simulated.show', ['payment' => $attemptUlid]);
            }
        };
    });

    [$cinema, $studio, $film, $showtime] = makePaymentFixture(pricePerSeat: 45000);
    $customer = User::factory()->customer()->create();

    // Case 1: 10 minutes left on booking -> attempt gets payment_attempt_minutes (8 minutes).
    $bookingLong = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1', 'A2'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);

    $responseLong = $this->actingAs($customer)
        ->post(route('bookings.payments.store', ['booking' => $bookingLong->ulid]), [
            'method' => PaymentMethod::Qris->value,
            'idempotency_key' => (string) Str::uuid(),
        ]);

    $attemptLong = PaymentAttempt::query()->where('booking_id', $bookingLong->id)->firstOrFail();

    $responseLong->assertStatus(303)
        ->assertRedirect(route('gateway.simulated.show', ['payment' => $attemptLong->ulid]));

    expect($attemptLong->status)->toBe(PaymentStatus::Initiated)
        ->and($attemptLong->is_active)->toBe(1)
        ->and($attemptLong->amount)->toBe(90000)
        ->and($attemptLong->gateway_reference)->toBe('SIM-'.strtoupper($attemptLong->ulid))
        ->and($attemptLong->expires_at->toIso8601String())->toBe($nowUtc->addMinutes(8)->toIso8601String())
        ->and($observedTransactionLevels)->toBe([0])
        ->and(AuditLog::query()->where('category', AuditCategory::Payment->value)->where('event', 'payment.attempt_started')->where('subject_id', $attemptLong->id)->count())->toBe(1);

    // Case 2 (E6): 3 minutes left on booking -> attempt capped at booking.expires_at (3 minutes).
    $startsAt = $nowUtc->addHours(8);
    $secondShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
        'price_per_seat' => 45000,
    ]);
    $bookingShort = Booking::factory()->for($customer)->for($secondShowtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(3),
    ]);

    $this->actingAs($customer)
        ->post(route('bookings.payments.store', ['booking' => $bookingShort->ulid]), [
            'method' => PaymentMethod::VirtualAccount->value,
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertStatus(303);

    $attemptShort = PaymentAttempt::query()->where('booking_id', $bookingShort->id)->firstOrFail();

    expect($attemptShort->expires_at->toIso8601String())->toBe($bookingShort->expires_at->toIso8601String())
        ->and($observedTransactionLevels)->toBe([0, 0]);

    expect(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-PY-03');

it('ignores tampered amount, total_amount, status, and user_id from client input', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makePaymentFixture(pricePerSeat: 55000);
    $customer = User::factory()->customer()->create();
    $otherUser = User::factory()->customer()->create();

    $booking = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1', 'A2'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);

    $this->actingAs($customer)
        ->post(route('bookings.payments.store', ['booking' => $booking->ulid]), [
            'method' => PaymentMethod::Ewallet->value,
            'idempotency_key' => (string) Str::uuid(),
            'amount' => 1,
            'total_amount' => 1,
            'status' => PaymentStatus::Succeeded->value,
            'user_id' => $otherUser->id,
        ])
        ->assertStatus(303);

    $attempt = PaymentAttempt::query()->where('booking_id', $booking->id)->firstOrFail();

    expect($attempt->amount)->toBe(110000)
        ->and($attempt->status)->toBe(PaymentStatus::Initiated)
        ->and($booking->refresh()->user_id)->toBe($customer->id);
})->group('T-PY-04', 'T-VL-07');

it('is idempotent when the same idempotency_key is sent 10 times', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    $chargeCalls = 0;
    $this->app->bind(PaymentGateway::class, function () use (&$chargeCalls): PaymentGateway {
        return new class($chargeCalls) implements PaymentGateway
        {
            public function __construct(private int &$calls) {}

            public function createCharge(ChargeRequest $request): ChargeResult
            {
                $this->calls++;

                return new ChargeResult(
                    reference: 'SIM-'.strtoupper($request->attemptUlid),
                    redirectUrl: route('gateway.simulated.show', ['payment' => $request->attemptUlid]),
                    expiresAt: $request->expiresAt,
                );
            }

            public function redirectUrlFor(string $attemptUlid, string $gatewayReference): string
            {
                return route('gateway.simulated.show', ['payment' => $attemptUlid]);
            }
        };
    });

    [$cinema, , , $showtime] = makePaymentFixture();
    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);

    $idempotencyKey = (string) Str::uuid();
    $redirectUrls = [];

    for ($i = 0; $i < 10; $i++) {
        $response = $this->actingAs($customer)
            ->post(route('bookings.payments.store', ['booking' => $booking->ulid]), [
                'method' => PaymentMethod::Qris->value,
                'idempotency_key' => $idempotencyKey,
            ]);
        $response->assertStatus(303);
        $redirectUrls[] = $response->headers->get('Location');
    }

    expect(PaymentAttempt::query()->where('booking_id', $booking->id)->count())->toBe(1)
        ->and($chargeCalls)->toBe(1)
        ->and(count(array_unique($redirectUrls)))->toBe(1);
})->group('T-PY-05');

it('rejects reusing the same idempotency_key for a different method or booking', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, $studio, $film, $showtime] = makePaymentFixture();
    $customer = User::factory()->customer()->create();

    $booking = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);

    $key = (string) Str::uuid();

    $this->actingAs($customer)
        ->post(route('bookings.payments.store', ['booking' => $booking->ulid]), [
            'method' => PaymentMethod::Qris->value,
            'idempotency_key' => $key,
        ])
        ->assertStatus(303);

    // Different method with same key.
    $this->actingAs($customer)
        ->post(route('bookings.payments.store', ['booking' => $booking->ulid]), [
            'method' => PaymentMethod::Ewallet->value,
            'idempotency_key' => $key,
        ])
        ->assertStatus(303)
        ->assertRedirect(route('bookings.show', ['booking' => $booking->ulid]))
        ->assertSessionHas('flash.error', __('messages.payment.idempotency_key_reuse'));

    // Different booking with same key.
    $startsAt = $nowUtc->addHours(9);
    $otherShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
    ]);
    $otherBooking = Booking::factory()->for($customer)->for($otherShowtime)->pendingPayment()->withSeats(['A2'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);

    $this->actingAs($customer)
        ->postJson(route('bookings.payments.store', ['booking' => $otherBooking->ulid]), [
            'method' => PaymentMethod::Qris->value,
            'idempotency_key' => $key,
        ])
        ->assertUnprocessable()
        ->assertJson(['message' => __('messages.payment.idempotency_key_reuse')]);

    expect(PaymentAttempt::query()->count())->toBe(1);
})->group('T-PY-07');

it('lazily expires overdue booking and rejects payment for expired, cancelled, or paid bookings', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, $studio, $film, $showtime] = makePaymentFixture();
    $customer = User::factory()->customer()->create();

    $overdueBooking = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->subMinute(),
    ]);

    $this->actingAs($customer)
        ->post(route('bookings.payments.store', ['booking' => $overdueBooking->ulid]), [
            'method' => PaymentMethod::Qris->value,
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertStatus(303)
        ->assertRedirect(route('bookings.show', ['booking' => $overdueBooking->ulid]))
        ->assertSessionHas('flash.error', __('messages.payment.booking_expired'));

    expect($overdueBooking->refresh()->status)->toBe(BookingStatus::Expired)
        ->and(BookingSeat::query()->where('booking_id', $overdueBooking->id)->where('is_active', 1)->count())->toBe(0)
        ->and(PaymentAttempt::query()->where('booking_id', $overdueBooking->id)->count())->toBe(0);

    $startsAt = $nowUtc->addHours(9);
    $otherShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
    ]);
    $cancelled = Booking::factory()->for($customer)->for($otherShowtime)->cancelled($nowUtc)->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
    ]);

    $this->actingAs($customer)
        ->postJson(route('bookings.payments.store', ['booking' => $cancelled->ulid]), [
            'method' => PaymentMethod::Qris->value,
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertUnprocessable()
        ->assertJson(['message' => __('messages.payment.booking_not_payable')]);

    $paid = Booking::factory()->for($customer)->for($otherShowtime)->paid($nowUtc)->withSeats(['A2'])->create([
        'cinema_id' => $cinema->id,
    ]);
    PaymentAttempt::factory()->for($paid)->succeeded($nowUtc)->create();

    $this->actingAs($customer)
        ->postJson(route('bookings.payments.store', ['booking' => $paid->ulid]), [
            'method' => PaymentMethod::Qris->value,
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertUnprocessable()
        ->assertJson(['message' => __('messages.payment.booking_not_payable')]);

    // Ticket issuance belongs to C5, so only IC-01 is expected here for the seeded paid booking.
    Artisan::call('richie:check-integrity');
    expect(Artisan::output())
        ->toContain('IC-02: 0 temuan')
        ->toContain('IC-03: 0 temuan')
        ->toContain('IC-04: 0 temuan');
})->group('T-PY-08');

it('marks attempt failed when gateway throws and allows retry with a new idempotency key', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    $shouldFail = true;
    $this->app->bind(PaymentGateway::class, function () use (&$shouldFail): PaymentGateway {
        return new class($shouldFail) implements PaymentGateway
        {
            public function __construct(private bool &$shouldFail) {}

            public function createCharge(ChargeRequest $request): ChargeResult
            {
                if ($this->shouldFail) {
                    throw new RuntimeException('Simulated upstream timeout');
                }

                return new ChargeResult(
                    reference: 'SIM-'.strtoupper($request->attemptUlid),
                    redirectUrl: route('gateway.simulated.show', ['payment' => $request->attemptUlid]),
                    expiresAt: $request->expiresAt,
                );
            }

            public function redirectUrlFor(string $attemptUlid, string $gatewayReference): string
            {
                return route('gateway.simulated.show', ['payment' => $attemptUlid]);
            }
        };
    });

    [$cinema, , , $showtime] = makePaymentFixture();
    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);

    $this->actingAs($customer)
        ->post(route('bookings.payments.store', ['booking' => $booking->ulid]), [
            'method' => PaymentMethod::Qris->value,
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertStatus(303)
        ->assertRedirect(route('bookings.show', ['booking' => $booking->ulid]))
        ->assertSessionHas('flash.error', __('messages.payment.gateway_unavailable'));

    $failedAttempt = PaymentAttempt::query()->where('booking_id', $booking->id)->firstOrFail();
    expect($failedAttempt->status)->toBe(PaymentStatus::Failed)
        ->and($failedAttempt->is_active)->toBeNull()
        ->and($failedAttempt->failure_reason)->toBe('gateway_error')
        ->and($failedAttempt->completed_at)->not->toBeNull();

    $shouldFail = false;

    $retryResponse = $this->actingAs($customer)
        ->post(route('bookings.payments.store', ['booking' => $booking->ulid]), [
            'method' => PaymentMethod::Ewallet->value,
            'idempotency_key' => (string) Str::uuid(),
        ]);

    $newAttempt = PaymentAttempt::query()
        ->where('booking_id', $booking->id)
        ->where('status', PaymentStatus::Initiated->value)
        ->firstOrFail();

    $retryResponse->assertStatus(303)
        ->assertRedirect(route('gateway.simulated.show', ['payment' => $newAttempt->ulid]));

    expect(PaymentAttempt::query()->where('booking_id', $booking->id)->count())->toBe(2)
        ->and($newAttempt->id)->not->toBe($failedAttempt->id)
        ->and($newAttempt->is_active)->toBe(1);
})->group('T-PY-09');

it('fails closed with 503 when payment simulation is disabled', function (): void {
    config(['richie_cinema.payment.simulation' => false]);

    [$cinema, , , $showtime] = makePaymentFixture();
    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
    ]);
    $attempt = PaymentAttempt::factory()->for($booking)->initiated()->create();

    $this->actingAs($customer)
        ->post(route('bookings.payments.store', ['booking' => $booking->ulid]), [
            'method' => PaymentMethod::Qris->value,
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertStatus(503);

    $this->actingAs($customer)
        ->get(route('gateway.simulated.show', ['payment' => $attempt->ulid]))
        ->assertStatus(503);

    expect(PaymentAttempt::query()->count())->toBe(1);
})->group('T-PY-25');

it('renders simulated gateway page without leaking internal ids and marks overdue attempts non-actionable', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makePaymentFixture(pricePerSeat: 60000);
    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);
    $attempt = PaymentAttempt::factory()->for($booking)->initiated()->create([
        'method' => PaymentMethod::VirtualAccount->value,
        'gateway_reference' => 'SIM-'.strtoupper((string) Str::ulid()),
        'expires_at' => $nowUtc->addMinutes(5),
    ]);

    $response = $this->actingAs($customer)
        ->get(route('gateway.simulated.show', ['payment' => $attempt->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/gateway/simulated')
            ->where('can_simulate', true)
            ->where('payment.ulid', $attempt->ulid)
            ->where('payment.method', PaymentMethod::VirtualAccount->value)
            ->where('payment.amount', 60000)
            ->where('payment.gateway_reference', $attempt->gateway_reference)
            ->where('payment.is_actionable', true)
            ->missing('payment.id')
            ->missing('payment.booking_id')
            ->missing('payment.idempotency_key')
            ->where('booking.ulid', $booking->ulid)
        );

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');

    $this->travelTo($nowUtc->addMinutes(6));

    $this->actingAs($customer)
        ->get(route('gateway.simulated.show', ['payment' => $attempt->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can_simulate', false)
            ->where('payment.status', PaymentStatus::Expired->value)
            ->where('payment.is_actionable', false)
        );

    expect($attempt->refresh()->status)->toBe(PaymentStatus::Expired);
})->group('T-PY-26');

it('throttles payment attempts at 10 requests per minute per user', function (): void {
    [$cinema, , , $showtime] = makePaymentFixture();
    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
    ]);

    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($customer)
            ->post(route('bookings.payments.store', ['booking' => $booking->ulid]), [
                'method' => PaymentMethod::Qris->value,
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertStatus(303);
    }

    $this->actingAs($customer)
        ->post(route('bookings.payments.store', ['booking' => $booking->ulid]), [
            'method' => PaymentMethod::Qris->value,
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertTooManyRequests();
})->group('T-PY-30');

it('validates method enum and idempotency_key boundaries on StartPaymentRequest', function (
    mixed $method,
    mixed $idempotencyKey,
    string $expectedErrorField,
): void {
    [$cinema, , , $showtime] = makePaymentFixture();
    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
    ]);

    $this->actingAs($customer)
        ->postJson(route('bookings.payments.store', ['booking' => $booking->ulid]), [
            'method' => $method,
            'idempotency_key' => $idempotencyKey,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$expectedErrorField]);
})->with([
    'missing method' => [null, str_repeat('a', 20), 'method'],
    'invalid method' => ['bitcoin', str_repeat('a', 20), 'method'],
    'key too short (19)' => ['qris', str_repeat('a', 19), 'idempotency_key'],
    'key too long (65)' => ['qris', str_repeat('a', 65), 'idempotency_key'],
    'key invalid chars' => ['qris', str_repeat('a', 19).'!', 'idempotency_key'],
])->group('T-VL-01');

it('keeps checkout query count constant regardless of seat count', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, $studio, $film, $showtimeOne] = makePaymentFixture();
    $customer = User::factory()->customer()->create();

    $bookingOne = Booking::factory()->for($customer)->for($showtimeOne)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);

    $startsAt = $nowUtc->addHours(10);
    $showtimeSix = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
    ]);
    $bookingSix = Booking::factory()->for($customer)->for($showtimeSix)->pendingPayment()->withSeats(['A1', 'A2', 'A3', 'A4', 'B1', 'B2'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);

    $measureQueries = function (string $bookingUlid) use ($customer): int {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($customer)
            ->get(route('bookings.show', ['booking' => $bookingUlid]))
            ->assertOk();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $queriesForOneSeat = $measureQueries($bookingOne->ulid);
    $queriesForSixSeats = $measureQueries($bookingSix->ulid);

    expect($queriesForSixSeats)->toBe($queriesForOneSeat)
        ->and($queriesForSixSeats)->toBeLessThanOrEqual(12);
})->group('T-PY-32');

it('redirects back when reusing the idempotency key of a failed or overdue initiated attempt', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, $studio, $film, $showtime] = makePaymentFixture();
    $customer = User::factory()->customer()->create();

    $bookingFailed = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);
    $failedAttempt = PaymentAttempt::factory()->for($bookingFailed)->failed('gateway_error')->create([
        'method' => PaymentMethod::Qris->value,
    ]);

    $this->actingAs($customer)
        ->post(route('bookings.payments.store', ['booking' => $bookingFailed->ulid]), [
            'method' => PaymentMethod::Qris->value,
            'idempotency_key' => $failedAttempt->idempotency_key,
        ])
        ->assertStatus(303)
        ->assertRedirect(route('bookings.show', ['booking' => $bookingFailed->ulid]))
        ->assertSessionHas('flash.error', __('messages.payment.attempt_not_active'));

    expect(PaymentAttempt::query()->where('booking_id', $bookingFailed->id)->count())->toBe(1);

    $startsAt = $nowUtc->addHours(7);
    $otherShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
    ]);
    $bookingOverdue = Booking::factory()->for($customer)->for($otherShowtime)->pendingPayment()->withSeats(['A2'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);
    $overdueAttempt = PaymentAttempt::factory()->for($bookingOverdue)->initiated()->create([
        'method' => PaymentMethod::Ewallet->value,
        'expires_at' => $nowUtc->subSecond(),
    ]);

    $this->actingAs($customer)
        ->post(route('bookings.payments.store', ['booking' => $bookingOverdue->ulid]), [
            'method' => PaymentMethod::Ewallet->value,
            'idempotency_key' => $overdueAttempt->idempotency_key,
        ])
        ->assertStatus(303)
        ->assertRedirect(route('bookings.show', ['booking' => $bookingOverdue->ulid]))
        ->assertSessionHas('flash.error', __('messages.payment.attempt_not_active'));

    expect($overdueAttempt->refresh()->status)->toBe(PaymentStatus::Expired)
        ->and($overdueAttempt->is_active)->toBeNull();
})->group('T-PY-05', 'T-PY-09');

it('reuses a valid active attempt with a new key and replaces an overdue active attempt', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makePaymentFixture();
    $customer = User::factory()->customer()->create();

    $booking = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);
    $activeAttempt = PaymentAttempt::factory()->for($booking)->initiated()->create([
        'method' => PaymentMethod::Qris->value,
        'gateway_reference' => 'SIM-'.strtoupper((string) Str::ulid()),
        'expires_at' => $nowUtc->addMinutes(5),
    ]);

    $this->actingAs($customer)
        ->post(route('bookings.payments.store', ['booking' => $booking->ulid]), [
            'method' => PaymentMethod::Ewallet->value,
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertStatus(303)
        ->assertRedirect(route('gateway.simulated.show', ['payment' => $activeAttempt->ulid]));

    expect(PaymentAttempt::query()->where('booking_id', $booking->id)->count())->toBe(1);

    // Move past the attempt deadline while the booking itself still has time remaining.
    $this->travelTo($nowUtc->addMinutes(6));

    $this->actingAs($customer)
        ->post(route('bookings.payments.store', ['booking' => $booking->ulid]), [
            'method' => PaymentMethod::VirtualAccount->value,
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertStatus(303);

    $newAttempt = PaymentAttempt::query()
        ->where('booking_id', $booking->id)
        ->where('status', PaymentStatus::Initiated->value)
        ->firstOrFail();

    expect($activeAttempt->refresh()->status)->toBe(PaymentStatus::Expired)
        ->and($newAttempt->id)->not->toBe($activeAttempt->id)
        ->and($newAttempt->method)->toBe(PaymentMethod::VirtualAccount);
})->group('T-PY-03', 'T-PY-08');

it('handles already-expired bookings, missing ownership in action, and simulation disabled in gateway', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, $studio, $film, $showtime] = makePaymentFixture();
    $owner = User::factory()->customer()->create();
    $otherUser = User::factory()->customer()->create();

    $alreadyExpired = Booking::factory()->for($owner)->for($showtime)->expired($nowUtc->subMinute())->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
    ]);

    $this->actingAs($owner)
        ->postJson(route('bookings.payments.store', ['booking' => $alreadyExpired->ulid]), [
            'method' => PaymentMethod::Qris->value,
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertUnprocessable()
        ->assertJson(['message' => __('messages.payment.booking_expired')]);

    expect(fn () => app(StartPaymentAttempt::class)->handle(
        user: $otherUser,
        bookingUlid: $alreadyExpired->ulid,
        method: PaymentMethod::Qris,
        idempotencyKey: (string) Str::uuid(),
    ))->toThrow(ModelNotFoundException::class);

    $startsAt = $nowUtc->addHours(8);
    $secondShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
    ]);
    $pending = Booking::factory()->for($owner)->for($secondShowtime)->pendingPayment()->withSeats(['A2'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);

    config(['richie_cinema.payment.simulation' => false]);

    expect(fn () => app(StartPaymentAttempt::class)->handle(
        user: $owner,
        bookingUlid: $pending->ulid,
        method: PaymentMethod::Qris,
        idempotencyKey: (string) Str::uuid(),
    ))->toThrow(SimulationDisabled::class);

    $failedAttempt = PaymentAttempt::query()->where('booking_id', $pending->id)->firstOrFail();
    expect($failedAttempt->status)->toBe(PaymentStatus::Failed)
        ->and($failedAttempt->is_active)->toBeNull()
        ->and($failedAttempt->failure_reason)->toBe('simulation_disabled');
})->group('T-PY-02', 'T-PY-08', 'T-PY-25');

it('handles concurrent phase-two reference writes and attempt state changes gracefully', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, $studio, $film, $showtime] = makePaymentFixture();
    $customer = User::factory()->customer()->create();

    $bookingExistingRef = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);
    $concurrentRef = 'SIM-CONCURRENT-'.strtoupper((string) Str::ulid());

    $this->app->bind(PaymentGateway::class, function () use ($concurrentRef): PaymentGateway {
        return new class($concurrentRef) implements PaymentGateway
        {
            public function __construct(private readonly string $ref) {}

            public function createCharge(ChargeRequest $request): ChargeResult
            {
                DB::table('payment_attempts')
                    ->where('ulid', $request->attemptUlid)
                    ->update(['gateway_reference' => $this->ref]);

                return new ChargeResult(
                    reference: 'SIM-UNUSED-'.strtoupper($request->attemptUlid),
                    redirectUrl: 'https://unused.example/pay',
                    expiresAt: $request->expiresAt,
                );
            }

            public function redirectUrlFor(string $attemptUlid, string $gatewayReference): string
            {
                return route('gateway.simulated.show', ['payment' => $attemptUlid]).'?ref='.$gatewayReference;
            }
        };
    });

    $result = app(StartPaymentAttempt::class)->handle(
        user: $customer,
        bookingUlid: $bookingExistingRef->ulid,
        method: PaymentMethod::Qris,
        idempotencyKey: (string) Str::uuid(),
    );

    expect($result->attempt->gateway_reference)->toBe($concurrentRef)
        ->and($result->redirectUrl)->toContain('ref='.$concurrentRef);

    $startsAt = $nowUtc->addHours(9);
    $otherShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
    ]);
    $bookingCancelledMidFlight = Booking::factory()->for($customer)->for($otherShowtime)->pendingPayment()->withSeats(['A2'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(10),
    ]);

    $this->app->bind(PaymentGateway::class, function () use ($nowUtc): PaymentGateway {
        return new class($nowUtc) implements PaymentGateway
        {
            public function __construct(private readonly CarbonImmutable $nowUtc) {}

            public function createCharge(ChargeRequest $request): ChargeResult
            {
                DB::table('payment_attempts')
                    ->where('ulid', $request->attemptUlid)
                    ->update([
                        'status' => PaymentStatus::Expired->value,
                        'is_active' => null,
                        'completed_at' => $this->nowUtc,
                        'failure_reason' => 'booking_cancelled',
                    ]);

                return new ChargeResult(
                    reference: 'SIM-'.strtoupper($request->attemptUlid),
                    redirectUrl: route('gateway.simulated.show', ['payment' => $request->attemptUlid]),
                    expiresAt: $request->expiresAt,
                );
            }

            public function redirectUrlFor(string $attemptUlid, string $gatewayReference): string
            {
                return route('gateway.simulated.show', ['payment' => $attemptUlid]);
            }
        };
    });

    expect(fn () => app(StartPaymentAttempt::class)->handle(
        user: $customer,
        bookingUlid: $bookingCancelledMidFlight->ulid,
        method: PaymentMethod::Qris,
        idempotencyKey: (string) Str::uuid(),
    ))->toThrow(BookingNotPayable::class);
})->group('T-PY-06', 'T-PY-08');

it('lazily expires an overdue booking when opening the simulated gateway page', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, , , $showtime] = makePaymentFixture();
    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->for($customer)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowUtc->addMinutes(5),
    ]);
    $attempt = PaymentAttempt::factory()->for($booking)->initiated()->create([
        'gateway_reference' => 'SIM-'.strtoupper((string) Str::ulid()),
        'expires_at' => $nowUtc->addMinutes(8),
    ]);

    $this->travelTo($nowUtc->addMinutes(6));

    $this->actingAs($customer)
        ->get(route('gateway.simulated.show', ['payment' => $attempt->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can_simulate', false)
            ->where('booking.status', BookingStatus::Expired->value)
            ->where('payment.status', PaymentStatus::Expired->value)
        );

    expect($booking->refresh()->status)->toBe(BookingStatus::Expired)
        ->and($attempt->refresh()->status)->toBe(PaymentStatus::Expired);
})->group('T-PY-26', 'T-PY-08');
