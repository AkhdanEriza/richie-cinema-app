<?php

declare(strict_types=1);

use App\Actions\Booking\CancelBooking;
use App\Actions\Booking\ExpireBookings;
use App\Actions\Payment\DispatchSimulatedCallback;
use App\Actions\Payment\HandlePaymentCallback;
use App\Actions\Payment\StartPaymentAttempt;
use App\Enums\AuditCategory;
use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentWebhookOutcome;
use App\Enums\TicketStatus;
use App\Exceptions\CannotCancelPaidBooking;
use App\Exceptions\WebhookVerificationException;
use App\Infrastructure\Payments\HmacWebhookVerifier;
use App\Jobs\DeliverSimulatedCallback;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingSeat;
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
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * @param  list<string>  $seatLabels
 * @return array{0: User, 1: Booking, 2: PaymentAttempt, 3: Showtime}
 */
function makePendingCallbackFixture(array $seatLabels = ['A1', 'A2'], int $pricePerSeat = 45000): array
{
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create([
        'grid_rows' => 2,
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
 * @return array{body: string, headers: array<string, string>, event_id: string}
 */
function makeSignedCallback(
    PaymentAttempt $attempt,
    string $eventType = 'payment.succeeded',
    ?int $amount = null,
    ?string $eventId = null,
    ?int $timestamp = null,
    ?string $secret = null,
    ?string $referenceOverride = null,
): array {
    $resolvedEventId = $eventId ?? 'evt_'.strtolower((string) Str::ulid());
    $resolvedTimestamp = $timestamp ?? CarbonImmutable::now('UTC')->getTimestamp();
    $resolvedSecret = $secret ?? (string) config('richie_cinema.payment.webhook_secret');

    $body = json_encode([
        'event_id' => $resolvedEventId,
        'type' => $eventType,
        'created_at' => CarbonImmutable::now('UTC')->toIso8601String(),
        'data' => [
            'reference' => $referenceOverride ?? $attempt->gateway_reference,
            'attempt_ulid' => $attempt->ulid,
            'amount' => $amount ?? $attempt->amount,
            'currency' => 'IDR',
        ],
    ], JSON_THROW_ON_ERROR);

    return [
        'body' => $body,
        'headers' => [
            HmacWebhookVerifier::TIMESTAMP_HEADER => (string) $resolvedTimestamp,
            HmacWebhookVerifier::SIGNATURE_HEADER => HmacWebhookVerifier::sign($body, $resolvedTimestamp, $resolvedSecret),
        ],
        'event_id' => $resolvedEventId,
    ];
}

beforeEach(function (): void {
    Cache::flush();
    config([
        'richie_cinema.payment.simulation' => true,
        'richie_cinema.payment.webhook_secret' => str_repeat('ab', 32),
        'richie_cinema.payment.webhook_secret_previous' => null,
        'richie_cinema.payment.webhook_url' => 'http://nginx/webhooks/payments/simulated',
        'richie_cinema.ticket.token_key' => str_repeat('cd', 32),
    ]);
});

it('processes a valid payment.succeeded callback, issues tickets, clears claim expiry, queues email without QR, and logs audit', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);
    Notification::fake();

    [$customer, $booking, $attempt] = makePendingCallbackFixture(['A1', 'A2', 'A3']);
    $callback = makeSignedCallback($attempt, 'payment.succeeded');

    $result = app(HandlePaymentCallback::class)->handle($callback['body'], $callback['headers']);

    $booking->refresh();
    $attempt->refresh();

    expect($result->status)->toBe(PaymentWebhookOutcome::Processed->value)
        ->and($result->outcome)->toBe(PaymentWebhookOutcome::Processed)
        ->and($attempt->status)->toBe(PaymentStatus::Succeeded)
        ->and($attempt->is_active)->toBeNull()
        ->and($attempt->completed_at)->not->toBeNull()
        ->and($booking->status)->toBe(BookingStatus::Paid)
        ->and($booking->is_pending)->toBeNull()
        ->and($booking->paid_at)->not->toBeNull();

    $claims = BookingSeat::query()->where('booking_id', $booking->id)->get();
    expect($claims)->toHaveCount(3)
        ->and($claims->every(static fn (BookingSeat $claim): bool => $claim->is_active === 1 && $claim->expires_at === null))->toBeTrue();

    $tickets = Ticket::query()->whereIn('booking_seat_id', $claims->pluck('id'))->get();
    expect($tickets)->toHaveCount(3)
        ->and($tickets->every(static fn (Ticket $ticket): bool => $ticket->status === TicketStatus::Valid))->toBeTrue();

    expect(PaymentWebhookEvent::query()->where('event_id', $callback['event_id'])->where('outcome', PaymentWebhookOutcome::Processed->value)->count())->toBe(1);

    Notification::assertSentTo($customer, BookingPaidNotification::class, function (BookingPaidNotification $notification) use ($customer, $booking): bool {
        $mail = $notification->toMail($customer);
        $rendered = implode(' ', array_merge($mail->introLines, $mail->outroLines));

        return $notification->bookingUlid === $booking->ulid
            && $notification->seatLabels === ['A1', 'A2', 'A3']
            && $notification->afterCommit === true
            && str_contains($mail->actionUrl ?? '', $booking->ulid)
            && ! str_contains($rendered, 'RC1.')
            && ! str_contains($rendered, '<svg');
    });

    expect(AuditLog::query()->where('category', AuditCategory::Payment->value)->where('event', 'payment.succeeded')->where('subject_id', $attempt->id)->count())->toBe(1);

    // Paid booking cannot be cancelled (T-PY-23).
    expect(static fn () => app(CancelBooking::class)->handle($customer, $booking->ulid))
        ->toThrow(CannotCancelPaidBooking::class);

    expect(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-PY-10', 'T-PY-23', 'T-TK-23');

it('treats duplicate callback delivery idempotently without extra tickets or notifications', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);
    Notification::fake();

    [$customer, $booking, $attempt] = makePendingCallbackFixture(['A1', 'A2']);
    $callback = makeSignedCallback($attempt, 'payment.succeeded');

    $first = app(HandlePaymentCallback::class)->handle($callback['body'], $callback['headers']);
    $second = app(HandlePaymentCallback::class)->handle($callback['body'], $callback['headers']);

    expect($first->status)->toBe('processed')
        ->and($second->status)->toBe('duplicate')
        ->and(Ticket::query()->count())->toBe(2)
        ->and(PaymentWebhookEvent::query()->where('event_id', $callback['event_id'])->count())->toBe(1);

    Notification::assertSentToTimes($customer, BookingPaidNotification::class, 1);
    expect(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-PY-11');

it('rejects invalid signature, stale timestamp, and oversized body without touching the database', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);

    $tempDir = sys_get_temp_dir().'/richie-webhook-sec-'.bin2hex(random_bytes(8));
    mkdir($tempDir, 0775, true);
    $securityLogPath = $tempDir.'/security.log';

    config([
        'logging.channels.security.channels' => ['security_stderr'],
        'logging.channels.security_stderr.handler_with.stream' => $securityLogPath,
    ]);
    Log::forgetChannel('security');
    Log::forgetChannel('security_stderr');

    try {
        [, $booking, $attempt] = makePendingCallbackFixture(['A1']);
        $valid = makeSignedCallback($attempt, 'payment.succeeded');

        // 1. Invalid signature (401)
        DB::flushQueryLog();
        DB::enableQueryLog();

        $badSigHeaders = $valid['headers'];
        $badSigHeaders[HmacWebhookVerifier::SIGNATURE_HEADER] = 'v1='.str_repeat('0', 64);

        try {
            app(HandlePaymentCallback::class)->handle($valid['body'], $badSigHeaders);
            $this->fail('Expected invalid signature exception.');
        } catch (WebhookVerificationException $exception) {
            expect($exception->statusCode)->toBe(401);
        }

        expect(DB::getQueryLog())->toBeEmpty();

        // 2. Stale timestamp (400)
        DB::flushQueryLog();
        $staleTimestamp = $nowUtc->subSeconds(301)->getTimestamp();
        $staleHeaders = [
            HmacWebhookVerifier::TIMESTAMP_HEADER => (string) $staleTimestamp,
            HmacWebhookVerifier::SIGNATURE_HEADER => HmacWebhookVerifier::sign(
                $valid['body'],
                $staleTimestamp,
                (string) config('richie_cinema.payment.webhook_secret'),
            ),
        ];

        try {
            app(HandlePaymentCallback::class)->handle($valid['body'], $staleHeaders);
            $this->fail('Expected stale timestamp exception.');
        } catch (WebhookVerificationException $exception) {
            expect($exception->statusCode)->toBe(400);
        }

        expect(DB::getQueryLog())->toBeEmpty();

        // 3. Oversized body (413)
        DB::flushQueryLog();

        try {
            app(HandlePaymentCallback::class)->handle(str_repeat('z', 8193), []);
            $this->fail('Expected payload too large exception.');
        } catch (WebhookVerificationException $exception) {
            expect($exception->statusCode)->toBe(413);
        }

        expect(DB::getQueryLog())->toBeEmpty();
        DB::disableQueryLog();

        expect(PaymentWebhookEvent::query()->count())->toBe(0)
            ->and($booking->refresh()->status)->toBe(BookingStatus::PendingPayment)
            ->and($attempt->refresh()->status)->toBe(PaymentStatus::Initiated);

        $logContent = (string) file_get_contents($securityLogPath);
        expect($logContent)
            ->toContain('security.webhook_signature_invalid')
            ->toContain('security.webhook_stale')
            ->not->toContain($valid['event_id']);
    } finally {
        Log::forgetChannel('security');
        Log::forgetChannel('security_stderr');
        @unlink($securityLogPath);
        @rmdir($tempDir);
    }
})->group('T-PY-13', 'T-PY-14', 'T-PY-15');

it('rejects amount mismatch without marking booking paid', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);
    Notification::fake();

    [, $booking, $attempt] = makePendingCallbackFixture(['A1', 'A2'], pricePerSeat: 50000);
    $callback = makeSignedCallback($attempt, 'payment.succeeded', amount: 1000);

    $result = app(HandlePaymentCallback::class)->handle($callback['body'], $callback['headers']);

    expect($result->status)->toBe(PaymentWebhookOutcome::RejectedAmountMismatch->value)
        ->and($attempt->refresh()->status)->toBe(PaymentStatus::Failed)
        ->and($attempt->failure_reason)->toBe('amount_mismatch')
        ->and($booking->refresh()->status)->toBe(BookingStatus::PendingPayment)
        ->and(Ticket::query()->count())->toBe(0)
        ->and(PaymentWebhookEvent::query()->where('event_id', $callback['event_id'])->value('outcome'))->toBe(PaymentWebhookOutcome::RejectedAmountMismatch);

    Notification::assertNothingSent();
})->group('T-PY-16');

it('records late_after_expiry anomaly when payment.succeeded arrives for expired or overdue booking', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);
    Notification::fake();

    [, $booking, $attempt] = makePendingCallbackFixture(['A1']);
    $booking->forceFill(['expires_at' => $nowUtc->subSecond()])->save();

    $callback = makeSignedCallback($attempt, 'payment.succeeded');
    $result = app(HandlePaymentCallback::class)->handle($callback['body'], $callback['headers']);

    expect($result->status)->toBe(PaymentWebhookOutcome::LateAfterExpiry->value)
        ->and($booking->refresh()->status)->toBe(BookingStatus::Expired)
        ->and($attempt->refresh()->status)->toBe(PaymentStatus::Expired)
        ->and(Ticket::query()->count())->toBe(0)
        ->and(PaymentWebhookEvent::query()->where('event_id', $callback['event_id'])->value('outcome'))->toBe(PaymentWebhookOutcome::LateAfterExpiry)
        ->and(AuditLog::query()->where('event', 'payment.late_success_anomaly')->where('subject_id', $attempt->id)->count())->toBe(1);

    Notification::assertNothingSent();
    expect(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-PY-17');

it('records ignored_state and late success anomaly when payment.succeeded arrives for cancelled booking', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);
    Notification::fake();

    [$customer, $booking, $attempt] = makePendingCallbackFixture(['A1']);
    app(CancelBooking::class)->handle($customer, $booking->ulid);

    $callback = makeSignedCallback($attempt, 'payment.succeeded');
    $result = app(HandlePaymentCallback::class)->handle($callback['body'], $callback['headers']);

    expect($result->status)->toBe(PaymentWebhookOutcome::IgnoredState->value)
        ->and($booking->refresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($attempt->refresh()->status)->toBe(PaymentStatus::Expired)
        ->and(Ticket::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('event', 'payment.late_success_anomaly')->where('subject_id', $attempt->id)->count())->toBe(1);

    Notification::assertNothingSent();
    expect(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-PY-18');

it('handles payment.failed allowing retry and payment.expired keeping booking pending', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$customer, $booking, $attempt] = makePendingCallbackFixture(['A1']);
    $failedCallback = makeSignedCallback($attempt, 'payment.failed');

    $failedResult = app(HandlePaymentCallback::class)->handle($failedCallback['body'], $failedCallback['headers']);

    expect($failedResult->status)->toBe('processed')
        ->and($attempt->refresh()->status)->toBe(PaymentStatus::Failed)
        ->and($attempt->is_active)->toBeNull()
        ->and($booking->refresh()->status)->toBe(BookingStatus::PendingPayment);

    // Retry with a new idempotency key succeeds while booking hold is still active.
    $retry = app(StartPaymentAttempt::class)->handle(
        user: $customer,
        bookingUlid: $booking->ulid,
        method: PaymentMethod::Ewallet,
        idempotencyKey: (string) Str::uuid(),
    );

    $expiredCallback = makeSignedCallback($retry->attempt, 'payment.expired');
    $expiredResult = app(HandlePaymentCallback::class)->handle($expiredCallback['body'], $expiredCallback['headers']);

    expect($expiredResult->status)->toBe('processed')
        ->and($retry->attempt->refresh()->status)->toBe(PaymentStatus::Expired)
        ->and($retry->attempt->is_active)->toBeNull()
        ->and($booking->refresh()->status)->toBe(BookingStatus::PendingPayment)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-PY-19', 'T-PY-20');

it('returns unknown_reference and logs warning without inserting webhook event', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);
    Log::spy();

    [, , $attempt] = makePendingCallbackFixture(['A1']);
    $callback = makeSignedCallback($attempt, 'payment.succeeded', referenceOverride: 'SIM-UNKNOWNREF123456');

    $result = app(HandlePaymentCallback::class)->handle($callback['body'], $callback['headers']);

    expect($result->status)->toBe('unknown_reference')
        ->and(PaymentWebhookEvent::query()->count())->toBe(0);

    Log::shouldHaveReceived('warning')->withArgs(
        static fn (string $message): bool => $message === 'payment.webhook_unknown_reference',
    )->once();
})->group('T-PY-21');

it('dispatches DeliverSimulatedCallback with fixed event_id, retries with [10,30,90], logs failure, and supports expiry', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);
    Queue::fake();

    [, $booking, $attempt] = makePendingCallbackFixture(['A1']);
    $dispatched = app(DispatchSimulatedCallback::class)->handle($attempt, 'succeeded');

    expect($dispatched)->toBeTrue();

    /** @var DeliverSimulatedCallback|null $capturedJob */
    $capturedJob = null;
    Queue::assertPushed(DeliverSimulatedCallback::class, function (DeliverSimulatedCallback $job) use (&$capturedJob, $attempt): bool {
        $capturedJob = $job;

        return $job->eventType === 'payment.succeeded'
            && $job->gatewayReference === $attempt->gateway_reference
            && $job->tries === 3
            && $job->backoff() === [10, 30, 90];
    });

    assert($capturedJob instanceof DeliverSimulatedCallback);

    $seenEventIds = [];
    Http::fake(function (ClientRequest $request) use (&$seenEventIds) {
        $decoded = json_decode($request->body(), true, 16, JSON_THROW_ON_ERROR);
        $seenEventIds[] = $decoded['event_id'];

        expect($request->hasHeader(HmacWebhookVerifier::TIMESTAMP_HEADER))->toBeTrue()
            ->and($request->hasHeader(HmacWebhookVerifier::SIGNATURE_HEADER))->toBeTrue();

        return Http::response(['status' => 'error'], 500);
    });

    for ($i = 0; $i < 3; $i++) {
        expect(fn () => $capturedJob->handle(app(HttpFactory::class)))
            ->toThrow(RuntimeException::class, 'HTTP 500');
    }

    expect(count($seenEventIds))->toBe(3)
        ->and(count(array_unique($seenEventIds)))->toBe(1);

    $capturedJob->failed(new RuntimeException('HTTP 500'));

    expect(AuditLog::query()->where('event', 'payment.callback_delivery_failed')->where('subject_id', $attempt->id)->count())->toBe(1);

    // Attempt remains initiated until ExpireBookings expires it after its deadline.
    expect($attempt->refresh()->status)->toBe(PaymentStatus::Initiated);

    $this->travelTo($attempt->expires_at->addSecond());
    app(ExpireBookings::class)->handle();

    expect($attempt->refresh()->status)->toBe(PaymentStatus::Expired)
        ->and($booking->refresh()->status)->toBe(BookingStatus::PendingPayment)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-PY-27');

it('accepts rotated webhook secret during overlap and rejects old secret after removal', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);
    Notification::fake();

    $oldSecret = str_repeat('11', 32);
    $newSecret = str_repeat('22', 32);
    config([
        'richie_cinema.payment.webhook_secret' => $newSecret,
        'richie_cinema.payment.webhook_secret_previous' => $oldSecret,
    ]);

    [, $booking, $attempt] = makePendingCallbackFixture(['A1']);
    $oldSigned = makeSignedCallback($attempt, 'payment.failed', secret: $oldSecret);

    $result = app(HandlePaymentCallback::class)->handle($oldSigned['body'], $oldSigned['headers']);
    expect($result->status)->toBe('processed');

    config(['richie_cinema.payment.webhook_secret_previous' => null]);

    $rejectedOld = makeSignedCallback($attempt, 'payment.succeeded', secret: $oldSecret);
    expect(fn () => app(HandlePaymentCallback::class)->handle($rejectedOld['body'], $rejectedOld['headers']))
        ->toThrow(WebhookVerificationException::class);

    expect($booking->refresh()->status)->toBe(BookingStatus::PendingPayment);
})->group('T-CF-11');

it('keeps richie:check-integrity at zero findings across paid, failed, expired, cancelled, and late scenarios', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);
    Notification::fake();

    // Paid
    [, , $paidAttempt] = makePendingCallbackFixture(['A1', 'A2']);
    $cbPaid = makeSignedCallback($paidAttempt, 'payment.succeeded');
    app(HandlePaymentCallback::class)->handle($cbPaid['body'], $cbPaid['headers']);

    // Failed
    [, , $failedAttempt] = makePendingCallbackFixture(['A1']);
    $cbFail = makeSignedCallback($failedAttempt, 'payment.failed');
    app(HandlePaymentCallback::class)->handle($cbFail['body'], $cbFail['headers']);

    // Expired
    [, , $expiredAttempt] = makePendingCallbackFixture(['A1']);
    $cbExp = makeSignedCallback($expiredAttempt, 'payment.expired');
    app(HandlePaymentCallback::class)->handle($cbExp['body'], $cbExp['headers']);

    // Cancelled + late success
    [$cancelCustomer, $cancelBooking, $cancelAttempt] = makePendingCallbackFixture(['A1']);
    app(CancelBooking::class)->handle($cancelCustomer, $cancelBooking->ulid);
    $cbCancel = makeSignedCallback($cancelAttempt, 'payment.succeeded');
    app(HandlePaymentCallback::class)->handle($cbCancel['body'], $cbCancel['headers']);

    // Overdue + late success
    [, $lateBooking, $lateAttempt] = makePendingCallbackFixture(['A1']);
    $lateBooking->forceFill(['expires_at' => $nowUtc->subMinute()])->save();
    $cbLate = makeSignedCallback($lateAttempt, 'payment.succeeded');
    app(HandlePaymentCallback::class)->handle($cbLate['body'], $cbLate['headers']);

    expect(Artisan::call('richie:check-integrity'))->toBe(0)
        ->and(Artisan::output())
        ->toContain('IC-01: 0 temuan')
        ->toContain('IC-02: 0 temuan')
        ->toContain('IC-03: 0 temuan')
        ->toContain('IC-04: 0 temuan')
        ->toContain('IC-05: 0 temuan');
})->group('T-PY-31');
