<?php

declare(strict_types=1);

namespace App\Actions\Payment;

use App\Actions\Booking\ExpireBookings;
use App\Actions\Ticket\IssueTickets;
use App\Contracts\WebhookVerifier;
use App\Enums\AuditCategory;
use App\Enums\BookingStatus;
use App\Enums\OperationalEvent;
use App\Enums\PaymentStatus;
use App\Enums\PaymentWebhookOutcome;
use App\Exceptions\WebhookVerificationException;
use App\Logging\OperationalLogger;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\PaymentAttempt;
use App\Models\PaymentWebhookEvent;
use App\Models\User;
use App\Notifications\BookingPaidNotification;
use App\Payments\VerifiedEvent;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class HandlePaymentCallback
{
    private const string ROLLBACK_IGNORED_STATE = '__richie_callback_rollback_ignored_state__';

    public function __construct(
        private readonly WebhookVerifier $webhookVerifier,
        private readonly ExpireBookings $expireBookings,
        private readonly IssueTickets $issueTickets,
        private readonly AuditLogger $auditLogger,
        private readonly OperationalLogger $operationalLogger,
    ) {}

    /**
     * @param  array<string, list<string>|string|null>  $headers
     */
    public function handle(string $rawBody, array $headers, ?Request $request = null): HandlePaymentCallbackResult
    {
        try {
            $event = $this->webhookVerifier->verify($rawBody, $headers);
        } catch (WebhookVerificationException $exception) {
            if ($exception->operationalEvent !== null) {
                // Use file/stderr operational logging only so rejected callbacks never touch the database (OD-33).
                $this->operationalLogger->record($exception->operationalEvent, [
                    'reason' => $exception->reason,
                    'ip' => $request?->ip(),
                ]);
            }

            throw $exception;
        }

        $receivedAt = CarbonImmutable::now('UTC');

        try {
            $result = DB::transaction(
                fn (): array => $this->processInTransaction($event, $receivedAt),
                5,
            );
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'payment_webhook_events_event_id_unique')) {
                return new HandlePaymentCallbackResult(status: 'duplicate');
            }

            throw $exception;
        } catch (QueryException $exception) {
            if ($this->isDeadlockException($exception)) {
                $this->operationalLogger->record(OperationalEvent::DatabaseDeadlockRetriesExceeded, [
                    'action' => self::class,
                    'event_id' => $event->eventId,
                ]);
            }

            throw $exception;
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== self::ROLLBACK_IGNORED_STATE) {
                throw $exception;
            }

            return $this->recordIgnoredStateFallback($event, $receivedAt);
        }

        $this->runPostCommitSideEffects($result, $event, $request);

        return new HandlePaymentCallbackResult(
            status: $result['status'],
            outcome: $result['outcome'],
            bookingUlid: $result['booking_ulid'],
            attemptUlid: $result['attempt_ulid'],
        );
    }

    /**
     * @return array{
     *     status: string,
     *     outcome: PaymentWebhookOutcome|null,
     *     booking_id: int|null,
     *     booking_ulid: string|null,
     *     attempt_id: int|null,
     *     attempt_ulid: string|null,
     *     cinema_id: int|null,
     *     expected_amount: int|null,
     *     ticket_count: int,
     *     anomaly_reason: string|null,
     *     failure_reason: string|null,
     * }
     */
    private function processInTransaction(VerifiedEvent $event, CarbonImmutable $receivedAt): array
    {
        $attemptRef = PaymentAttempt::query()
            ->select(['id', 'booking_id'])
            ->where('gateway_reference', $event->reference)
            ->first();

        if ($attemptRef === null) {
            return $this->emptyResult('unknown_reference');
        }

        $booking = Booking::query()
            ->whereKey($attemptRef->booking_id)
            ->lockForUpdate()
            ->firstOrFail();

        $attempt = PaymentAttempt::query()
            ->whereKey($attemptRef->id)
            ->lockForUpdate()
            ->firstOrFail();

        if (PaymentWebhookEvent::query()->where('event_id', $event->eventId)->exists()) {
            return [
                'status' => 'duplicate',
                'outcome' => null,
                'booking_id' => $booking->id,
                'booking_ulid' => $booking->ulid,
                'attempt_id' => $attempt->id,
                'attempt_ulid' => $attempt->ulid,
                'cinema_id' => $booking->cinema_id,
                'expected_amount' => $attempt->amount,
                'ticket_count' => 0,
                'anomaly_reason' => null,
                'failure_reason' => null,
            ];
        }

        $nowUtc = CarbonImmutable::now('UTC');
        $ticketCount = 0;
        $anomalyReason = null;
        $failureReason = null;

        if ($event->type === 'payment.succeeded') {
            $handled = $this->handleSucceededEvent($booking, $attempt, $event, $nowUtc);
            $outcome = $handled['outcome'];
            $ticketCount = $handled['ticket_count'];
            $anomalyReason = $handled['anomaly_reason'];
            $failureReason = $handled['failure_reason'];
        } elseif ($event->type === 'payment.failed') {
            $outcome = $this->transitionAttemptFromInitiated($attempt, PaymentStatus::Failed, 'payment_declined', $nowUtc);
            $failureReason = $outcome === PaymentWebhookOutcome::Processed ? 'payment_declined' : null;
        } else {
            $outcome = $this->transitionAttemptFromInitiated($attempt, PaymentStatus::Expired, 'payment_expired', $nowUtc);
        }

        $this->recordWebhookEvent($event, $attempt->id, $outcome, $receivedAt, $nowUtc);

        return [
            'status' => $outcome->value,
            'outcome' => $outcome,
            'booking_id' => $booking->id,
            'booking_ulid' => $booking->ulid,
            'attempt_id' => $attempt->id,
            'attempt_ulid' => $attempt->ulid,
            'cinema_id' => $booking->cinema_id,
            'expected_amount' => $attempt->amount,
            'ticket_count' => $ticketCount,
            'anomaly_reason' => $anomalyReason,
            'failure_reason' => $failureReason,
        ];
    }

    /**
     * @return array{
     *     outcome: PaymentWebhookOutcome,
     *     ticket_count: int,
     *     anomaly_reason: string|null,
     *     failure_reason: string|null,
     * }
     */
    private function handleSucceededEvent(
        Booking $booking,
        PaymentAttempt $attempt,
        VerifiedEvent $event,
        CarbonImmutable $nowUtc,
    ): array {
        if ($booking->status === BookingStatus::Expired) {
            if ($attempt->status === PaymentStatus::Initiated) {
                $this->transitionAttemptFromInitiated($attempt, PaymentStatus::Expired, 'booking_expired', $nowUtc);
            }

            return [
                'outcome' => PaymentWebhookOutcome::LateAfterExpiry,
                'ticket_count' => 0,
                'anomaly_reason' => 'late_after_expiry',
                'failure_reason' => null,
            ];
        }

        if ($booking->status === BookingStatus::Cancelled) {
            if ($attempt->status === PaymentStatus::Initiated) {
                $this->transitionAttemptFromInitiated($attempt, PaymentStatus::Expired, 'booking_cancelled', $nowUtc);
            }

            return [
                'outcome' => PaymentWebhookOutcome::IgnoredState,
                'ticket_count' => 0,
                'anomaly_reason' => 'booking_cancelled',
                'failure_reason' => null,
            ];
        }

        if ($attempt->status !== PaymentStatus::Initiated || $booking->status !== BookingStatus::PendingPayment) {
            return [
                'outcome' => PaymentWebhookOutcome::IgnoredState,
                'ticket_count' => 0,
                'anomaly_reason' => null,
                'failure_reason' => null,
            ];
        }

        if ($booking->expires_at->lte($nowUtc)) {
            $this->expireBookings->expireBooking($booking->id, $nowUtc);

            return [
                'outcome' => PaymentWebhookOutcome::LateAfterExpiry,
                'ticket_count' => 0,
                'anomaly_reason' => 'late_after_expiry',
                'failure_reason' => null,
            ];
        }

        if ($event->amount !== $attempt->amount || $event->amount !== $booking->total_amount) {
            $this->transitionAttemptFromInitiated($attempt, PaymentStatus::Failed, 'amount_mismatch', $nowUtc);

            return [
                'outcome' => PaymentWebhookOutcome::RejectedAmountMismatch,
                'ticket_count' => 0,
                'anomaly_reason' => null,
                'failure_reason' => 'amount_mismatch',
            ];
        }

        $attemptAffected = DB::table('payment_attempts')
            ->where('id', $attempt->id)
            ->where('status', PaymentStatus::Initiated->value)
            ->where('is_active', 1)
            ->update([
                'status' => PaymentStatus::Succeeded->value,
                'is_active' => null,
                'completed_at' => $nowUtc,
                'failure_reason' => null,
                'updated_at' => $nowUtc,
            ]);

        $bookingAffected = DB::table('bookings')
            ->where('id', $booking->id)
            ->where('status', BookingStatus::PendingPayment->value)
            ->where('is_pending', 1)
            ->update([
                'status' => BookingStatus::Paid->value,
                'is_pending' => null,
                'paid_at' => $nowUtc,
                'updated_at' => $nowUtc,
            ]);

        if ($attemptAffected !== 1 || $bookingAffected !== 1) {
            throw new RuntimeException(self::ROLLBACK_IGNORED_STATE);
        }

        DB::table('booking_seats')
            ->where('booking_id', $booking->id)
            ->where('is_active', 1)
            ->update([
                'expires_at' => null,
                'updated_at' => $nowUtc,
            ]);

        $booking->refresh();
        $tickets = $this->issueTickets->handle($booking);

        return [
            'outcome' => PaymentWebhookOutcome::Processed,
            'ticket_count' => $tickets->count(),
            'anomaly_reason' => null,
            'failure_reason' => null,
        ];
    }

    private function transitionAttemptFromInitiated(
        PaymentAttempt $attempt,
        PaymentStatus $targetStatus,
        string $reason,
        CarbonImmutable $nowUtc,
    ): PaymentWebhookOutcome {
        if ($attempt->status !== PaymentStatus::Initiated) {
            return PaymentWebhookOutcome::IgnoredState;
        }

        $affected = DB::table('payment_attempts')
            ->where('id', $attempt->id)
            ->where('status', PaymentStatus::Initiated->value)
            ->where('is_active', 1)
            ->update([
                'status' => $targetStatus->value,
                'is_active' => null,
                'completed_at' => $nowUtc,
                'failure_reason' => $reason,
                'updated_at' => $nowUtc,
            ]);

        return $affected === 1
            ? PaymentWebhookOutcome::Processed
            : PaymentWebhookOutcome::IgnoredState;
    }

    private function recordWebhookEvent(
        VerifiedEvent $event,
        int $attemptId,
        PaymentWebhookOutcome $outcome,
        CarbonImmutable $receivedAt,
        CarbonImmutable $processedAt,
    ): void {
        PaymentWebhookEvent::query()->create([
            'event_id' => $event->eventId,
            'payment_attempt_id' => $attemptId,
            'event_type' => $event->type,
            'outcome' => $outcome,
            'payload' => $event->payload,
            'received_at' => $receivedAt,
            'processed_at' => $processedAt,
        ]);
    }

    private function recordIgnoredStateFallback(
        VerifiedEvent $event,
        CarbonImmutable $receivedAt,
    ): HandlePaymentCallbackResult {
        try {
            $result = DB::transaction(function () use ($event, $receivedAt): HandlePaymentCallbackResult {
                $attemptRef = PaymentAttempt::query()
                    ->select(['id', 'ulid', 'booking_id'])
                    ->where('gateway_reference', $event->reference)
                    ->first();

                if ($attemptRef === null) {
                    return new HandlePaymentCallbackResult(status: 'unknown_reference');
                }

                if (PaymentWebhookEvent::query()->where('event_id', $event->eventId)->exists()) {
                    return new HandlePaymentCallbackResult(
                        status: 'duplicate',
                        attemptUlid: $attemptRef->ulid,
                    );
                }

                $this->recordWebhookEvent(
                    $event,
                    $attemptRef->id,
                    PaymentWebhookOutcome::IgnoredState,
                    $receivedAt,
                    CarbonImmutable::now('UTC'),
                );

                return new HandlePaymentCallbackResult(
                    status: PaymentWebhookOutcome::IgnoredState->value,
                    outcome: PaymentWebhookOutcome::IgnoredState,
                    attemptUlid: $attemptRef->ulid,
                );
            }, 3);

            return $result;
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'payment_webhook_events_event_id_unique')) {
                return new HandlePaymentCallbackResult(status: 'duplicate');
            }

            throw $exception;
        }
    }

    /**
     * @param  array{
     *     status: string,
     *     outcome: PaymentWebhookOutcome|null,
     *     booking_id: int|null,
     *     booking_ulid: string|null,
     *     attempt_id: int|null,
     *     attempt_ulid: string|null,
     *     cinema_id: int|null,
     *     expected_amount: int|null,
     *     ticket_count: int,
     *     anomaly_reason: string|null,
     *     failure_reason: string|null,
     * }  $result
     */
    private function runPostCommitSideEffects(
        array $result,
        VerifiedEvent $event,
        ?Request $request,
    ): void {
        if ($result['status'] === 'unknown_reference') {
            Log::warning('payment.webhook_unknown_reference', [
                'event_id' => $event->eventId,
                'event_type' => $event->type,
                'gateway_reference' => $event->reference,
            ]);

            return;
        }

        if ($result['status'] === 'duplicate') {
            return;
        }

        $outcome = $result['outcome'];
        $attemptId = $result['attempt_id'];
        $cinemaId = $result['cinema_id'];

        if ($event->type === 'payment.succeeded' && $outcome === PaymentWebhookOutcome::Processed && $result['booking_id'] !== null) {
            try {
                $this->queueBookingPaidNotification($result['booking_id']);
            } catch (Throwable $exception) {
                Log::error('payment.notification_dispatch_failed', [
                    'booking_ulid' => $result['booking_ulid'],
                    'attempt_ulid' => $result['attempt_ulid'],
                    'event_id' => $event->eventId,
                    'exception' => $exception::class,
                ]);
            }

            try {
                $this->auditLogger->log(
                    category: AuditCategory::Payment,
                    event: 'payment.succeeded',
                    subjectType: PaymentAttempt::class,
                    subjectId: $attemptId,
                    cinemaId: $cinemaId,
                    request: $request,
                    metadata: [
                        'booking_ulid' => $result['booking_ulid'],
                        'attempt_ulid' => $result['attempt_ulid'],
                        'event_id' => $event->eventId,
                        'amount' => $event->amount,
                        'ticket_count' => $result['ticket_count'],
                    ],
                );
            } catch (Throwable $exception) {
                Log::error('payment.audit_log_failed', [
                    'booking_ulid' => $result['booking_ulid'],
                    'attempt_ulid' => $result['attempt_ulid'],
                    'event_id' => $event->eventId,
                    'exception' => $exception::class,
                ]);
            }

            return;
        }

        if ($result['anomaly_reason'] !== null && $outcome !== null) {
            $this->auditLogger->log(
                category: AuditCategory::Payment,
                event: 'payment.late_success_anomaly',
                subjectType: PaymentAttempt::class,
                subjectId: $attemptId,
                cinemaId: $cinemaId,
                request: $request,
                metadata: [
                    'booking_ulid' => $result['booking_ulid'],
                    'attempt_ulid' => $result['attempt_ulid'],
                    'event_id' => $event->eventId,
                    'reason' => $result['anomaly_reason'],
                    'outcome' => $outcome->value,
                ],
            );

            return;
        }

        if ($outcome === PaymentWebhookOutcome::RejectedAmountMismatch) {
            $this->auditLogger->log(
                category: AuditCategory::Payment,
                event: 'payment.failed',
                subjectType: PaymentAttempt::class,
                subjectId: $attemptId,
                cinemaId: $cinemaId,
                request: $request,
                metadata: [
                    'booking_ulid' => $result['booking_ulid'],
                    'attempt_ulid' => $result['attempt_ulid'],
                    'event_id' => $event->eventId,
                    'failure_reason' => 'amount_mismatch',
                    'expected_amount' => $result['expected_amount'],
                    'received_amount' => $event->amount,
                ],
            );

            return;
        }

        if ($event->type === 'payment.failed' && $outcome === PaymentWebhookOutcome::Processed) {
            $this->auditLogger->log(
                category: AuditCategory::Payment,
                event: 'payment.failed',
                subjectType: PaymentAttempt::class,
                subjectId: $attemptId,
                cinemaId: $cinemaId,
                request: $request,
                metadata: [
                    'booking_ulid' => $result['booking_ulid'],
                    'attempt_ulid' => $result['attempt_ulid'],
                    'event_id' => $event->eventId,
                    'failure_reason' => $result['failure_reason'] ?? 'payment_declined',
                ],
            );

            return;
        }

        if ($event->type === 'payment.expired' && $outcome === PaymentWebhookOutcome::Processed) {
            $this->auditLogger->log(
                category: AuditCategory::Payment,
                event: 'payment.expired',
                subjectType: PaymentAttempt::class,
                subjectId: $attemptId,
                cinemaId: $cinemaId,
                request: $request,
                metadata: [
                    'booking_ulid' => $result['booking_ulid'],
                    'attempt_ulid' => $result['attempt_ulid'],
                    'event_id' => $event->eventId,
                ],
            );
        }
    }

    private function queueBookingPaidNotification(int $bookingId): void
    {
        $booking = Booking::query()
            ->with([
                'user',
                'showtime' => static fn ($query) => $query->withTrashed(),
                'showtime.film' => static fn ($query) => $query->withTrashed(),
                'showtime.cinema',
                'showtime.studio',
                'bookingSeats' => static fn ($query) => $query->where('is_active', 1),
                'bookingSeats.seat',
            ])
            ->find($bookingId);

        if ($booking === null || ! $booking->user instanceof User) {
            return;
        }

        $seatLabels = $booking->bookingSeats
            ->map(static fn (BookingSeat $bookingSeat): string => $bookingSeat->seat->row_label.$bookingSeat->seat->number)
            ->sort(static fn (string $a, string $b): int => strnatcasecmp($a, $b))
            ->values()
            ->all();

        /** @var list<string> $seatLabels */
        $booking->user->notify(new BookingPaidNotification(
            bookingUlid: $booking->ulid,
            bookingCode: $booking->code,
            filmTitle: $booking->showtime->film->title,
            cinemaName: $booking->showtime->cinema->name,
            studioName: $booking->showtime->studio->name,
            startsAtIso: (string) $booking->showtime->starts_at->utc()->toIso8601String(),
            seatLabels: $seatLabels,
            totalAmount: $booking->total_amount,
        ));
    }

    /**
     * @return array{
     *     status: string,
     *     outcome: PaymentWebhookOutcome|null,
     *     booking_id: int|null,
     *     booking_ulid: string|null,
     *     attempt_id: int|null,
     *     attempt_ulid: string|null,
     *     cinema_id: int|null,
     *     expected_amount: int|null,
     *     ticket_count: int,
     *     anomaly_reason: string|null,
     *     failure_reason: string|null,
     * }
     */
    private function emptyResult(string $status): array
    {
        return [
            'status' => $status,
            'outcome' => null,
            'booking_id' => null,
            'booking_ulid' => null,
            'attempt_id' => null,
            'attempt_ulid' => null,
            'cinema_id' => null,
            'expected_amount' => null,
            'ticket_count' => 0,
            'anomaly_reason' => null,
            'failure_reason' => null,
        ];
    }

    private function isDeadlockException(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $driverCode = $exception->errorInfo[1] ?? null;

        return $sqlState === '40001' || $driverCode === 1213;
    }
}
