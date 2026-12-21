<?php

declare(strict_types=1);

namespace App\Actions\Payment;

use App\Actions\Booking\ExpireBookings;
use App\Contracts\PaymentGateway;
use App\Enums\AuditCategory;
use App\Enums\BookingStatus;
use App\Enums\OperationalEvent;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BookingExpired;
use App\Exceptions\BookingNotPayable;
use App\Exceptions\GatewayUnavailable;
use App\Exceptions\IdempotencyKeyReuse;
use App\Exceptions\SimulationDisabled;
use App\Logging\OperationalLogger;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Payments\ChargeRequest;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class StartPaymentAttempt
{
    private const string OUTCOME_CREATED = 'created';

    private const string OUTCOME_REUSED = 'reused';

    private const string OUTCOME_EXPIRED = 'expired';

    private const string OUTCOME_NOT_PAYABLE = 'not_payable';

    private const string OUTCOME_KEY_REUSE = 'key_reuse';

    public function __construct(
        private readonly PaymentGateway $paymentGateway,
        private readonly ExpireBookings $expireBookings,
        private readonly AuditLogger $auditLogger,
        private readonly OperationalLogger $operationalLogger,
    ) {}

    public function handle(
        User $user,
        string $bookingUlid,
        PaymentMethod $method,
        string $idempotencyKey,
        ?Request $request = null,
    ): StartPaymentResult {
        $phaseOne = $this->runPhaseOne($user, $bookingUlid, $method, $idempotencyKey);

        match ($phaseOne['outcome']) {
            self::OUTCOME_EXPIRED => throw BookingExpired::create($phaseOne['booking_ulid']),
            self::OUTCOME_NOT_PAYABLE => throw BookingNotPayable::create($phaseOne['booking_ulid']),
            self::OUTCOME_KEY_REUSE => throw IdempotencyKeyReuse::create($phaseOne['booking_ulid']),
            default => null,
        };

        $booking = $phaseOne['booking'];
        $attempt = $phaseOne['attempt'];
        assert($booking instanceof Booking && $attempt instanceof PaymentAttempt);

        $createdNew = $phaseOne['outcome'] === self::OUTCOME_CREATED;

        // Phase 2 runs strictly outside DB::transaction (OD-39, ES-DB-24).
        if ($attempt->status !== PaymentStatus::Initiated) {
            return new StartPaymentResult(
                attempt: $attempt,
                redirectUrl: route('bookings.show', ['booking' => $booking->ulid]),
                reusedExisting: true,
            );
        }

        if ($attempt->gateway_reference !== null) {
            $redirectUrl = $this->paymentGateway->redirectUrlFor($attempt->ulid, $attempt->gateway_reference);

            return new StartPaymentResult(
                attempt: $attempt,
                redirectUrl: $redirectUrl,
                reusedExisting: true,
            );
        }

        try {
            $charge = $this->paymentGateway->createCharge(new ChargeRequest(
                attemptUlid: $attempt->ulid,
                bookingUlid: $booking->ulid,
                bookingCode: $booking->code,
                method: $attempt->method,
                amount: $attempt->amount,
                expiresAt: $attempt->expires_at,
            ));
        } catch (SimulationDisabled $exception) {
            $this->markAttemptFailed($attempt->id, 'simulation_disabled');

            throw $exception;
        } catch (Throwable $exception) {
            $this->markAttemptFailed($attempt->id, 'gateway_error');

            Log::warning('payment.gateway_charge_failed', [
                'booking_ulid' => $booking->ulid,
                'attempt_ulid' => $attempt->ulid,
                'exception' => $exception::class,
            ]);

            throw GatewayUnavailable::create($booking->ulid);
        }

        $updated = DB::table('payment_attempts')
            ->where('id', $attempt->id)
            ->where('status', PaymentStatus::Initiated->value)
            ->whereNull('gateway_reference')
            ->update([
                'gateway_reference' => $charge->reference,
                'updated_at' => CarbonImmutable::now('UTC'),
            ]);

        $attempt->refresh();

        if ($updated === 1) {
            $redirectUrl = $charge->redirectUrl;
        } elseif ($attempt->gateway_reference !== null) {
            $redirectUrl = $this->paymentGateway->redirectUrlFor($attempt->ulid, $attempt->gateway_reference);
        } else {
            throw BookingNotPayable::create($booking->ulid);
        }

        if ($createdNew && $updated === 1) {
            $this->auditLogger->log(
                category: AuditCategory::Payment,
                event: 'payment.attempt_started',
                actor: $user,
                subjectType: PaymentAttempt::class,
                subjectId: $attempt->id,
                cinemaId: $booking->cinema_id,
                request: $request,
                metadata: [
                    'booking_ulid' => $booking->ulid,
                    'attempt_ulid' => $attempt->ulid,
                    'method' => $attempt->method->value,
                    'amount' => $attempt->amount,
                    'gateway_reference' => $attempt->gateway_reference,
                ],
            );
        }

        return new StartPaymentResult(
            attempt: $attempt,
            redirectUrl: $redirectUrl,
            reusedExisting: ! $createdNew,
        );
    }

    /**
     * @return array{
     *     outcome: string,
     *     booking_ulid: string,
     *     booking: Booking|null,
     *     attempt: PaymentAttempt|null,
     * }
     */
    private function runPhaseOne(
        User $user,
        string $bookingUlid,
        PaymentMethod $method,
        string $idempotencyKey,
    ): array {
        try {
            return DB::transaction(
                fn (): array => $this->createOrFindAttempt($user, $bookingUlid, $method, $idempotencyKey),
                3,
            );
        } catch (UniqueConstraintViolationException $exception) {
            return $this->recoverFromUniqueViolation($user, $bookingUlid, $method, $idempotencyKey, $exception);
        } catch (QueryException $exception) {
            if ($this->isDeadlockException($exception)) {
                $this->operationalLogger->record(OperationalEvent::DatabaseDeadlockRetriesExceeded, [
                    'action' => self::class,
                    'booking_ulid' => $bookingUlid,
                    'user_ulid' => $user->ulid,
                ]);
            }

            throw $exception;
        }
    }

    /**
     * @return array{
     *     outcome: string,
     *     booking_ulid: string,
     *     booking: Booking|null,
     *     attempt: PaymentAttempt|null,
     * }
     */
    private function createOrFindAttempt(
        User $user,
        string $bookingUlid,
        PaymentMethod $method,
        string $idempotencyKey,
    ): array {
        $booking = Booking::query()
            ->where('ulid', $bookingUlid)
            ->ownedBy($user)
            ->lockForUpdate()
            ->first();

        if ($booking === null) {
            throw (new ModelNotFoundException)->setModel(Booking::class, [$bookingUlid]);
        }

        // Read the clock after acquiring the lock so deadlines reflect time spent waiting.
        $nowUtc = CarbonImmutable::now('UTC');

        // Return markers instead of throwing inside DB::transaction so lazy expiry commits cleanly.
        if ($booking->status === BookingStatus::PendingPayment && $booking->expires_at->lte($nowUtc)) {
            $this->expireBookings->expireBooking($booking->id, $nowUtc);
            $booking->refresh();

            return [
                'outcome' => self::OUTCOME_EXPIRED,
                'booking_ulid' => $booking->ulid,
                'booking' => $booking,
                'attempt' => null,
            ];
        }

        if ($booking->status === BookingStatus::Expired) {
            return [
                'outcome' => self::OUTCOME_EXPIRED,
                'booking_ulid' => $booking->ulid,
                'booking' => $booking,
                'attempt' => null,
            ];
        }

        if ($booking->status !== BookingStatus::PendingPayment) {
            return [
                'outcome' => self::OUTCOME_NOT_PAYABLE,
                'booking_ulid' => $booking->ulid,
                'booking' => $booking,
                'attempt' => null,
            ];
        }

        $existingByKey = PaymentAttempt::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existingByKey !== null) {
            if ($existingByKey->booking_id !== $booking->id || $existingByKey->method !== $method) {
                return [
                    'outcome' => self::OUTCOME_KEY_REUSE,
                    'booking_ulid' => $booking->ulid,
                    'booking' => $booking,
                    'attempt' => null,
                ];
            }

            if ($existingByKey->status === PaymentStatus::Initiated && $existingByKey->expires_at->lte($nowUtc)) {
                $this->expireBookings->expireAttempt($existingByKey->id, $nowUtc);
                $existingByKey->refresh();
            }

            return [
                'outcome' => self::OUTCOME_REUSED,
                'booking_ulid' => $booking->ulid,
                'booking' => $booking,
                'attempt' => $existingByKey,
            ];
        }

        $activeAttempt = PaymentAttempt::query()
            ->where('booking_id', $booking->id)
            ->where('is_active', 1)
            ->first();

        if ($activeAttempt !== null) {
            if ($activeAttempt->expires_at->lte($nowUtc)) {
                $this->expireBookings->expireAttempt($activeAttempt->id, $nowUtc);
            } else {
                return [
                    'outcome' => self::OUTCOME_REUSED,
                    'booking_ulid' => $booking->ulid,
                    'booking' => $booking,
                    'attempt' => $activeAttempt,
                ];
            }
        }

        // Cap attempt expiry at the booking hold deadline so payments cannot outlive seat locks (OD-40, E6).
        $attemptMinutes = (int) config('richie_cinema.payment_attempt_minutes', 8);
        $candidateExpiry = $nowUtc->addMinutes($attemptMinutes);
        $expiresAt = $candidateExpiry->lessThan($booking->expires_at)
            ? $candidateExpiry
            : $booking->expires_at;

        $attempt = new PaymentAttempt;
        $attempt->forceFill([
            'ulid' => strtolower((string) Str::ulid()),
            'booking_id' => $booking->id,
            'idempotency_key' => $idempotencyKey,
            'method' => $method->value,
            'status' => PaymentStatus::Initiated->value,
            'amount' => $booking->total_amount,
            'is_active' => 1,
            'expires_at' => $expiresAt,
            'completed_at' => null,
            'gateway_reference' => null,
            'failure_reason' => null,
        ])->save();

        return [
            'outcome' => self::OUTCOME_CREATED,
            'booking_ulid' => $booking->ulid,
            'booking' => $booking,
            'attempt' => $attempt,
        ];
    }

    /**
     * @return array{
     *     outcome: string,
     *     booking_ulid: string,
     *     booking: Booking|null,
     *     attempt: PaymentAttempt|null,
     * }
     */
    private function recoverFromUniqueViolation(
        User $user,
        string $bookingUlid,
        PaymentMethod $method,
        string $idempotencyKey,
        UniqueConstraintViolationException $exception,
    ): array {
        $booking = Booking::query()
            ->where('ulid', $bookingUlid)
            ->ownedBy($user)
            ->first();

        if ($booking === null) {
            throw (new ModelNotFoundException)->setModel(Booking::class, [$bookingUlid]);
        }

        if ($this->isConstraintViolation($exception, 'payment_attempts_idempotency_key_unique')) {
            $existing = PaymentAttempt::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing === null) {
                throw $exception;
            }

            if ($existing->booking_id !== $booking->id || $existing->method !== $method) {
                return [
                    'outcome' => self::OUTCOME_KEY_REUSE,
                    'booking_ulid' => $booking->ulid,
                    'booking' => $booking,
                    'attempt' => null,
                ];
            }

            return [
                'outcome' => self::OUTCOME_REUSED,
                'booking_ulid' => $booking->ulid,
                'booking' => $booking,
                'attempt' => $existing,
            ];
        }

        if ($this->isConstraintViolation($exception, 'payment_attempts_booking_id_is_active_unique')) {
            $active = PaymentAttempt::query()
                ->where('booking_id', $booking->id)
                ->where('is_active', 1)
                ->first();

            if ($active === null) {
                throw $exception;
            }

            return [
                'outcome' => self::OUTCOME_REUSED,
                'booking_ulid' => $booking->ulid,
                'booking' => $booking,
                'attempt' => $active,
            ];
        }

        throw $exception;
    }

    private function markAttemptFailed(int $attemptId, string $reason): void
    {
        $nowUtc = CarbonImmutable::now('UTC');

        DB::table('payment_attempts')
            ->where('id', $attemptId)
            ->where('status', PaymentStatus::Initiated->value)
            ->where('is_active', 1)
            ->whereNull('gateway_reference')
            ->update([
                'status' => PaymentStatus::Failed->value,
                'is_active' => null,
                'completed_at' => $nowUtc,
                'failure_reason' => Str::limit($reason, 120, ''),
                'updated_at' => $nowUtc,
            ]);
    }

    private function isConstraintViolation(UniqueConstraintViolationException $exception, string $constraintName): bool
    {
        return str_contains($exception->getMessage(), $constraintName);
    }

    private function isDeadlockException(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $driverCode = $exception->errorInfo[1] ?? null;

        return $sqlState === '40001' || $driverCode === 1213;
    }
}
