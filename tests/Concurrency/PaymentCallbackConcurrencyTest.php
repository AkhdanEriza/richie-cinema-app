<?php

declare(strict_types=1);

use App\Actions\Payment\HandlePaymentCallback;
use App\Actions\Payment\StartPaymentAttempt;
use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Infrastructure\Payments\HmacWebhookVerifier;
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
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\Support\Concurrency\ConcurrencyHarness;

beforeEach(function (): void {
    config([
        'richie_cinema.payment.simulation' => true,
        'richie_cinema.payment.webhook_secret' => str_repeat('ab', 32),
        'richie_cinema.payment.webhook_secret_previous' => null,
        'richie_cinema.ticket.token_key' => str_repeat('cd', 32),
    ]);
});

/**
 * @param  list<string>  $seatLabels
 * @return array{0: User, 1: Booking, 2: PaymentAttempt}
 */
function makeCallbackConcurrencyFixture(array $seatLabels = ['A1', 'A2', 'A3']): array
{
    $cinema = Cinema::factory()->create(['slug' => 'aeon-cb-conc-'.Str::lower(Str::random(6))]);
    $studio = Studio::factory()->for($cinema)->create([
        'name' => 'Studio 1',
        'grid_rows' => 1,
        'grid_cols' => 4,
    ]);

    foreach (range(1, 4) as $number) {
        $seat = new Seat([
            'studio_id' => $studio->id,
            'row_label' => 'A',
            'number' => $number,
            'grid_row' => 1,
            'grid_col' => $number,
        ]);
        $seat->is_enabled = true;
        $seat->save();
    }

    $film = Film::factory()->nowShowing()->create(['slug' => 'film-cb-conc-'.Str::lower(Str::random(6))]);
    $startsAt = CarbonImmutable::now('UTC')->addHours(6);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
        'price_per_seat' => 45000,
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

    return [$customer, $booking, $attempt];
}

/**
 * @return array{body: string, headers: array<string, string>, event_id: string}
 */
function buildConcurrentSignedCallback(PaymentAttempt $attempt): array
{
    $eventId = 'evt_'.strtolower((string) Str::ulid());
    $timestamp = CarbonImmutable::now('UTC')->getTimestamp();
    $secret = (string) config('richie_cinema.payment.webhook_secret');
    $body = json_encode([
        'event_id' => $eventId,
        'type' => 'payment.succeeded',
        'created_at' => CarbonImmutable::now('UTC')->toIso8601String(),
        'data' => [
            'reference' => $attempt->gateway_reference,
            'attempt_ulid' => $attempt->ulid,
            'amount' => $attempt->amount,
            'currency' => 'IDR',
        ],
    ], JSON_THROW_ON_ERROR);

    return [
        'body' => $body,
        'headers' => [
            HmacWebhookVerifier::TIMESTAMP_HEADER => (string) $timestamp,
            HmacWebhookVerifier::SIGNATURE_HEADER => HmacWebhookVerifier::sign($body, $timestamp, $secret),
        ],
        'event_id' => $eventId,
    ];
}

it('issues exactly one ticket set when two identical callbacks arrive concurrently', function (): void {
    [, $booking, $attempt] = makeCallbackConcurrencyFixture(['A1', 'A2']);
    $callback = buildConcurrentSignedCallback($attempt);
    $body = $callback['body'];
    $headers = $callback['headers'];

    /** @var array<string, string> $results */
    $results = ConcurrencyHarness::run([
        'worker_1' => static fn (): string => app(HandlePaymentCallback::class)->handle($body, $headers)->status,
        'worker_2' => static fn (): string => app(HandlePaymentCallback::class)->handle($body, $headers)->status,
    ]);

    $counts = array_count_values(array_values($results));

    expect($counts['processed'] ?? 0)->toBe(1)
        ->and($counts['duplicate'] ?? 0)->toBe(1)
        ->and($booking->refresh()->status)->toBe(BookingStatus::Paid)
        ->and($attempt->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and(Ticket::query()->count())->toBe(2)
        ->and(PaymentWebhookEvent::query()->where('event_id', $callback['event_id'])->count())->toBe(1)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-PY-12');

it('issues exactly one ticket set when 100 identical payment.succeeded callbacks arrive in parallel', function (): void {
    [, $booking, $attempt] = makeCallbackConcurrencyFixture(['A1', 'A2', 'A3']);
    $callback = buildConcurrentSignedCallback($attempt);
    $body = $callback['body'];
    $headers = $callback['headers'];

    $tasks = [];
    for ($i = 0; $i < 100; $i++) {
        $tasks['cb_'.$i] = static fn (): string => app(HandlePaymentCallback::class)->handle($body, $headers)->status;
    }

    /** @var array<string, string> $results */
    $results = ConcurrencyHarness::run($tasks, barrierTimeoutSeconds: 30.0, processTimeoutSeconds: 120);
    $counts = array_count_values(array_values($results));

    expect($results)->toHaveCount(100)
        ->and($counts['processed'] ?? 0)->toBe(1)
        ->and($counts['duplicate'] ?? 0)->toBe(99)
        ->and($booking->refresh()->status)->toBe(BookingStatus::Paid)
        ->and($attempt->refresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and(Ticket::query()->count())->toBe(3)
        ->and(PaymentWebhookEvent::query()->where('event_id', $callback['event_id'])->count())->toBe(1)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('PERF-02');

it('creates exactly one active payment attempt when 100 parallel payment requests hit one booking', function (): void {
    $cinema = Cinema::factory()->create(['slug' => 'aeon-pay-stress-'.Str::lower(Str::random(6))]);
    $studio = Studio::factory()->for($cinema)->create([
        'name' => 'Studio 1',
        'grid_rows' => 1,
        'grid_cols' => 2,
    ]);
    $seat = new Seat([
        'studio_id' => $studio->id,
        'row_label' => 'A',
        'number' => 1,
        'grid_row' => 1,
        'grid_col' => 1,
    ]);
    $seat->is_enabled = true;
    $seat->save();

    $film = Film::factory()->nowShowing()->create(['slug' => 'film-pay-stress-'.Str::lower(Str::random(6))]);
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

    $customerId = $customer->id;
    $bookingUlid = $booking->ulid;
    $sharedKey = (string) Str::uuid();
    $tasks = [];

    for ($i = 0; $i < 100; $i++) {
        // Half share one idempotency key with the same method; half use distinct keys across methods.
        $key = $i < 50 ? $sharedKey : (string) Str::uuid();
        $method = $i < 50
            ? PaymentMethod::Qris
            : ($i % 2 === 0 ? PaymentMethod::Ewallet : PaymentMethod::VirtualAccount);

        $tasks['pay_'.$i] = static function () use ($customerId, $bookingUlid, $key, $method): string {
            $actor = User::query()->findOrFail($customerId);

            return app(StartPaymentAttempt::class)->handle(
                user: $actor,
                bookingUlid: $bookingUlid,
                method: $method,
                idempotencyKey: $key,
            )->attempt->ulid;
        };
    }

    /** @var array<string, string> $attemptUlids */
    $attemptUlids = ConcurrencyHarness::run($tasks, barrierTimeoutSeconds: 30.0, processTimeoutSeconds: 120);

    expect($attemptUlids)->toHaveCount(100)
        ->and(count(array_unique(array_values($attemptUlids))))->toBe(1)
        ->and(PaymentAttempt::query()->where('booking_id', $booking->id)->count())->toBe(1)
        ->and(PaymentAttempt::query()->where('booking_id', $booking->id)->where('is_active', 1)->count())->toBe(1)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('PERF-03');
