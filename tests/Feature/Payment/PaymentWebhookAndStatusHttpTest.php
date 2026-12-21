<?php

declare(strict_types=1);

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Infrastructure\Payments\HmacWebhookVerifier;
use App\Jobs\DeliverSimulatedCallback;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\PaymentAttempt;
use App\Models\PaymentWebhookEvent;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\BookingPaidNotification;
use App\Support\RateLimitCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @param  list<string>  $seatLabels
 * @return array{0: User, 1: Booking, 2: PaymentAttempt, 3: Showtime}
 */
function makeWebhookHttpFixture(array $seatLabels = ['A1', 'A2'], int $pricePerSeat = 45000): array
{
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create([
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

    $film = Film::factory()->nowShowing()->create();
    $startsAt = CarbonImmutable::now('UTC')->addHours(6);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
        'price_per_seat' => $pricePerSeat,
    ]);

    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()
        ->for($customer)
        ->for($showtime)
        ->pendingPayment()
        ->withSeats($seatLabels)
        ->create([
            'cinema_id' => $cinema->id,
            'expires_at' => CarbonImmutable::now('UTC')->addMinutes(10),
        ]);

    $attemptUlid = strtolower((string) Str::ulid());
    $attempt = PaymentAttempt::factory()->for($booking)->initiated()->create([
        'ulid' => $attemptUlid,
        'method' => PaymentMethod::Qris->value,
        'gateway_reference' => 'SIM-'.strtoupper($attemptUlid),
        'amount' => $booking->total_amount,
        'expires_at' => CarbonImmutable::now('UTC')->addMinutes(8),
    ]);

    return [$customer, $booking, $attempt, $showtime];
}

/**
 * @return array{body: string, headers: array<string, string>}
 */
function buildSignedWebhookHttpRequest(
    PaymentAttempt $attempt,
    string $eventType = 'payment.succeeded',
    ?int $timestamp = null,
    ?string $signatureOverride = null,
): array {
    $resolvedTimestamp = $timestamp ?? CarbonImmutable::now('UTC')->getTimestamp();
    $body = json_encode([
        'event_id' => 'evt_'.strtolower((string) Str::ulid()),
        'type' => $eventType,
        'created_at' => CarbonImmutable::now('UTC')->toIso8601String(),
        'data' => [
            'reference' => $attempt->gateway_reference,
            'attempt_ulid' => $attempt->ulid,
            'amount' => $attempt->amount,
            'currency' => 'IDR',
        ],
    ], JSON_THROW_ON_ERROR);

    $signature = $signatureOverride ?? HmacWebhookVerifier::sign(
        $body,
        $resolvedTimestamp,
        (string) config('richie_cinema.payment.webhook_secret'),
    );

    return [
        'body' => $body,
        'headers' => [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RICHIECINEMA_TIMESTAMP' => (string) $resolvedTimestamp,
            'HTTP_X_RICHIECINEMA_SIGNATURE' => $signature,
        ],
    ];
}

beforeEach(function (): void {
    Cache::flush();
    config([
        'richie_cinema.payment.simulation' => true,
        'richie_cinema.payment.webhook_secret' => str_repeat('ab', 32),
        'richie_cinema.payment.webhook_secret_previous' => null,
        'richie_cinema.ticket.token_key' => str_repeat('cd', 32),
    ]);
});

it('processes signed webhook over HTTP without session cookies and rejects invalid requests', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);
    Notification::fake();

    [$customer, $booking, $attempt] = makeWebhookHttpFixture(['A1', 'A2']);
    $valid = buildSignedWebhookHttpRequest($attempt, 'payment.succeeded');

    $response = $this->call(
        'POST',
        route('webhooks.payments.simulated'),
        [],
        [],
        [],
        $valid['headers'],
        $valid['body'],
    );

    $response->assertOk()->assertJson(['status' => 'processed']);
    expect($response->headers->getCookies())->toBeEmpty()
        ->and($booking->refresh()->status)->toBe(BookingStatus::Paid)
        ->and($attempt->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and(Ticket::query()->count())->toBe(2);

    Notification::assertSentToTimes($customer, BookingPaidNotification::class, 1);

    // Invalid signature -> 401
    $badSig = buildSignedWebhookHttpRequest($attempt, 'payment.succeeded', signatureOverride: 'v1='.str_repeat('0', 64));
    $this->call('POST', route('webhooks.payments.simulated'), [], [], [], $badSig['headers'], $badSig['body'])
        ->assertStatus(401)
        ->assertJson(['status' => 'invalid_signature']);

    // Stale timestamp -> 400
    $stale = buildSignedWebhookHttpRequest($attempt, 'payment.succeeded', timestamp: $nowUtc->subSeconds(301)->getTimestamp());
    $this->call('POST', route('webhooks.payments.simulated'), [], [], [], $stale['headers'], $stale['body'])
        ->assertStatus(400)
        ->assertJson(['status' => 'stale_timestamp']);

    // Oversized body -> 413
    $this->call('POST', route('webhooks.payments.simulated'), [], [], [], ['CONTENT_TYPE' => 'application/json'], str_repeat('a', 8193))
        ->assertStatus(413)
        ->assertJson(['status' => 'payload_too_large']);

    // Malformed JSON -> 400
    $malformed = '{invalid-json';
    $ts = $nowUtc->getTimestamp();
    $this->call(
        'POST',
        route('webhooks.payments.simulated'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RICHIECINEMA_TIMESTAMP' => (string) $ts,
            'HTTP_X_RICHIECINEMA_SIGNATURE' => HmacWebhookVerifier::sign($malformed, $ts, (string) config('richie_cinema.payment.webhook_secret')),
        ],
        $malformed,
    )->assertStatus(400)->assertJson(['status' => 'invalid_payload']);

    expect(PaymentWebhookEvent::query()->count())->toBe(1);
})->group('T-PY-10', 'T-PY-13', 'T-PY-14', 'T-PY-15');

it('throttles webhook endpoint at 120 requests per minute per IP and fails closed when Redis is down', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);

    $url = route('webhooks.payments.simulated');

    for ($i = 0; $i < 120; $i++) {
        RateLimiter::hit('webhook:webhook|10.92.0.1', 60);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.92.0.1'])
        ->postJson($url, [])
        ->assertTooManyRequests();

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

    $this->withServerVariables(['REMOTE_ADDR' => '10.92.0.2'])
        ->postJson($url, [])
        ->assertStatus(503);
})->group('T-PY-30');

it('dispatches callback job on simulated gateway POST, validates outcome, enforces ownership, and checks simulation flag', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);
    Queue::fake();

    [$owner, $booking, $attempt] = makeWebhookHttpFixture(['A1']);
    $otherCustomer = User::factory()->customer()->create();
    $unverifiedOwner = User::factory()->unverified()->create();

    $this->actingAs($otherCustomer)
        ->post(route('gateway.simulated.store', ['payment' => $attempt->ulid]), ['outcome' => 'succeeded'])
        ->assertNotFound();

    $unverifiedBooking = Booking::factory()->for($unverifiedOwner)->for($booking->showtime)->pendingPayment()->withSeats(['A2'])->create([
        'cinema_id' => $booking->cinema_id,
    ]);
    $unverifiedAttempt = PaymentAttempt::factory()->for($unverifiedBooking)->initiated()->create([
        'gateway_reference' => 'SIM-'.strtoupper((string) Str::ulid()),
    ]);
    $this->actingAs($unverifiedOwner)
        ->post(route('gateway.simulated.store', ['payment' => $unverifiedAttempt->ulid]), ['outcome' => 'succeeded'])
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($owner)
        ->postJson(route('gateway.simulated.store', ['payment' => $attempt->ulid]), ['outcome' => 'refunded'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['outcome']);

    $this->actingAs($owner)
        ->post(route('gateway.simulated.store', ['payment' => $attempt->ulid]), ['outcome' => 'succeeded'])
        ->assertStatus(303)
        ->assertRedirect(route('bookings.payments.show', [
            'booking' => $booking->ulid,
            'payment' => $attempt->ulid,
        ]));

    Queue::assertPushed(DeliverSimulatedCallback::class, 1);

    config(['richie_cinema.payment.simulation' => false]);
    $this->actingAs($owner)
        ->post(route('gateway.simulated.store', ['payment' => $attempt->ulid]), ['outcome' => 'succeeded'])
        ->assertStatus(503);
})->group('T-PY-25', 'T-PY-26', 'T-VL-01');

it('renders waiting status with no-store and redirects on succeeded, failed, or expired outcomes', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);
    Notification::fake();

    [$owner, $booking, $attempt] = makeWebhookHttpFixture(['A1', 'A2']);
    $otherCustomer = User::factory()->customer()->create();

    // Non-owner gets 404.
    $this->actingAs($otherCustomer)
        ->get(route('bookings.payments.show', ['booking' => $booking->ulid, 'payment' => $attempt->ulid]))
        ->assertNotFound();

    // Mismatched booking/payment ULID pair gets 404.
    $otherStartsAt = $booking->showtime->starts_at->addHours(3);
    $otherShowtime = Showtime::factory()
        ->for($booking->showtime->cinema)
        ->for($booking->showtime->studio)
        ->for($booking->showtime->film)
        ->create([
            'starts_at' => $otherStartsAt,
            'ends_at' => $otherStartsAt->addMinutes(120),
        ]);
    $otherBooking = Booking::factory()->for($owner)->for($otherShowtime)->pendingPayment()->withSeats(['B1'])->create([
        'cinema_id' => $booking->cinema_id,
    ]);
    $this->actingAs($owner)
        ->get(route('bookings.payments.show', ['booking' => $otherBooking->ulid, 'payment' => $attempt->ulid]))
        ->assertNotFound();

    // Waiting state renders payment-status page with no-store and no internal IDs.
    $waitingResponse = $this->actingAs($owner)
        ->get(route('bookings.payments.show', ['booking' => $booking->ulid, 'payment' => $attempt->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/bookings/payment-status')
            ->where('payment.ulid', $attempt->ulid)
            ->where('payment.status', PaymentStatus::Initiated->value)
            ->where('booking.ulid', $booking->ulid)
            ->where('poll_interval_seconds', 2)
            ->where('max_poll_seconds', 60)
            ->missing('payment.id')
            ->missing('payment.booking_id')
            ->missing('payment.idempotency_key')
        );

    expect((string) $waitingResponse->headers->get('Cache-Control'))->toContain('no-store');

    // Succeeded redirects to bookings.show and renders issued tickets without token_hash.
    $cb = buildSignedWebhookHttpRequest($attempt, 'payment.succeeded');
    $this->call('POST', route('webhooks.payments.simulated'), [], [], [], $cb['headers'], $cb['body'])->assertOk();

    $this->actingAs($owner)
        ->get(route('bookings.payments.show', ['booking' => $booking->ulid, 'payment' => $attempt->ulid]))
        ->assertStatus(303)
        ->assertRedirect(route('bookings.show', ['booking' => $booking->ulid]))
        ->assertSessionHas('flash.success', __('messages.payment.succeeded'));

    $this->actingAs($owner)
        ->get(route('bookings.show', ['booking' => $booking->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/bookings/show')
            ->where('booking.status', BookingStatus::Paid->value)
            ->has('tickets', 2)
            ->where('tickets.0.seat_label', 'A1')
            ->where('tickets.1.seat_label', 'A2')
            ->missing('tickets.0.token_hash')
            ->missing('tickets.0.id')
        );

    // Failed redirects back to bookings.show with error flash.
    [$failOwner, $failBooking, $failAttempt] = makeWebhookHttpFixture(['A1']);
    $failCb = buildSignedWebhookHttpRequest($failAttempt, 'payment.failed');
    $this->call('POST', route('webhooks.payments.simulated'), [], [], [], $failCb['headers'], $failCb['body'])->assertOk();

    $this->actingAs($failOwner)
        ->get(route('bookings.payments.show', ['booking' => $failBooking->ulid, 'payment' => $failAttempt->ulid]))
        ->assertStatus(303)
        ->assertRedirect(route('bookings.show', ['booking' => $failBooking->ulid]))
        ->assertSessionHas('flash.error', __('messages.payment.failed'));

    // Expired redirects back to bookings.show with error flash.
    [$expOwner, $expBooking, $expAttempt] = makeWebhookHttpFixture(['A1']);
    $expCb = buildSignedWebhookHttpRequest($expAttempt, 'payment.expired');
    $this->call('POST', route('webhooks.payments.simulated'), [], [], [], $expCb['headers'], $expCb['body'])->assertOk();

    $this->actingAs($expOwner)
        ->get(route('bookings.payments.show', ['booking' => $expBooking->ulid, 'payment' => $expAttempt->ulid]))
        ->assertStatus(303)
        ->assertRedirect(route('bookings.show', ['booking' => $expBooking->ulid]))
        ->assertSessionHas('flash.error', __('messages.payment.attempt_expired'));
})->group('T-PY-29', 'T-PY-26');

it('keeps payment status and paid booking query counts constant regardless of seat count', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);
    Notification::fake();

    [$customerOne, $bookingOne, $attemptOne] = makeWebhookHttpFixture(['A1']);
    [$customerSix, $bookingSix, $attemptSix] = makeWebhookHttpFixture(['A1', 'A2', 'A3', 'A4', 'B1', 'B2']);

    $measure = function (User $user, string $url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($user)->get($url)->assertOk();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $statusOne = $measure($customerOne, route('bookings.payments.show', ['booking' => $bookingOne->ulid, 'payment' => $attemptOne->ulid]));
    $statusSix = $measure($customerSix, route('bookings.payments.show', ['booking' => $bookingSix->ulid, 'payment' => $attemptSix->ulid]));

    expect($statusSix)->toBe($statusOne)
        ->and($statusSix)->toBeLessThanOrEqual(12);

    $cbOne = buildSignedWebhookHttpRequest($attemptOne, 'payment.succeeded');
    $cbSix = buildSignedWebhookHttpRequest($attemptSix, 'payment.succeeded');
    $this->call('POST', route('webhooks.payments.simulated'), [], [], [], $cbOne['headers'], $cbOne['body'])->assertOk();
    $this->call('POST', route('webhooks.payments.simulated'), [], [], [], $cbSix['headers'], $cbSix['body'])->assertOk();

    $paidOne = $measure($customerOne, route('bookings.show', ['booking' => $bookingOne->ulid]));
    $paidSix = $measure($customerSix, route('bookings.show', ['booking' => $bookingSix->ulid]));

    expect($paidSix)->toBe($paidOne)
        ->and($paidSix)->toBeLessThanOrEqual(12);
})->group('T-PY-32');
