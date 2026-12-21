<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Enums\OperationalEvent;
use App\Enums\PaymentStatus;
use App\Logging\OperationalLogger;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ExpireBookings
{
    public const string HEARTBEAT_CACHE_KEY = 'scheduler:last_run';

    public function __construct(
        private readonly OperationalLogger $operationalLogger,
    ) {}

    /**
     * @return array{expired_bookings: int, expired_attempts: int, failed: int}
     */
    public function handle(?CarbonImmutable $nowUtc = null): array
    {
        $now = ($nowUtc ?? CarbonImmutable::now('UTC'))->utc();
        $expiredBookings = 0;
        $expiredAttempts = 0;
        $failed = 0;

        Booking::query()
            ->select('id')
            ->where('status', BookingStatus::PendingPayment->value)
            ->where('expires_at', '<=', $now)
            ->chunkById(100, function (Collection $bookings) use ($now, &$expiredBookings, &$failed): void {
                foreach ($bookings as $booking) {
                    try {
                        if ($this->expireBooking($booking->id, $now)) {
                            $expiredBookings++;
                        }
                    } catch (Throwable $exception) {
                        $failed++;
                        $this->operationalLogger->record(OperationalEvent::BookingExpireFailed, [
                            'booking_id' => $booking->id,
                            'exception' => $exception::class,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }
            });

        PaymentAttempt::query()
            ->select('id')
            ->where('status', PaymentStatus::Initiated->value)
            ->where('is_active', 1)
            ->where('expires_at', '<=', $now)
            ->chunkById(100, function (Collection $attempts) use ($now, &$expiredAttempts, &$failed): void {
                foreach ($attempts as $attempt) {
                    try {
                        if ($this->expireAttempt($attempt->id, $now)) {
                            $expiredAttempts++;
                        }
                    } catch (Throwable $exception) {
                        $failed++;
                        $this->operationalLogger->record(OperationalEvent::BookingExpireFailed, [
                            'payment_attempt_id' => $attempt->id,
                            'exception' => $exception::class,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }
            });

        $this->recordHeartbeat($now);

        $summary = [
            'expired_bookings' => $expiredBookings,
            'expired_attempts' => $expiredAttempts,
            'failed' => $failed,
        ];

        Log::info('booking.expire_completed', $summary);

        return $summary;
    }

    public function expireBooking(int $bookingId, ?CarbonImmutable $nowUtc = null): bool
    {
        $now = ($nowUtc ?? CarbonImmutable::now('UTC'))->utc();

        if (DB::transactionLevel() > 0) {
            return $this->expireSingleBooking($bookingId, $now);
        }

        return DB::transaction(fn (): bool => $this->expireSingleBooking($bookingId, $now), 3);
    }

    private function expireSingleBooking(int $bookingId, CarbonImmutable $nowUtc): bool
    {
        $booking = Booking::query()
            ->whereKey($bookingId)
            ->lockForUpdate()
            ->first();

        if (
            $booking === null
            || $booking->status !== BookingStatus::PendingPayment
            || $booking->expires_at->gt($nowUtc)
        ) {
            return false;
        }

        $affected = DB::table('bookings')
            ->where('id', $bookingId)
            ->where('status', BookingStatus::PendingPayment->value)
            ->where('expires_at', '<=', $nowUtc)
            ->update([
                'status' => BookingStatus::Expired->value,
                'is_pending' => null,
                'expired_at' => $nowUtc,
                'updated_at' => $nowUtc,
            ]);

        if ($affected !== 1) {
            return false;
        }

        DB::table('booking_seats')
            ->where('booking_id', $bookingId)
            ->where('is_active', 1)
            ->update([
                'is_active' => null,
                'released_at' => $nowUtc,
                'updated_at' => $nowUtc,
            ]);

        DB::table('payment_attempts')
            ->where('booking_id', $bookingId)
            ->where('status', PaymentStatus::Initiated->value)
            ->where('is_active', 1)
            ->update([
                'status' => PaymentStatus::Expired->value,
                'is_active' => null,
                'completed_at' => $nowUtc,
                'failure_reason' => 'booking_expired',
                'updated_at' => $nowUtc,
            ]);

        return true;
    }

    public function expireAttempt(int $attemptId, ?CarbonImmutable $nowUtc = null): bool
    {
        $now = ($nowUtc ?? CarbonImmutable::now('UTC'))->utc();

        if (DB::transactionLevel() > 0) {
            return $this->expireSingleAttempt($attemptId, $now);
        }

        return DB::transaction(fn (): bool => $this->expireSingleAttempt($attemptId, $now), 3);
    }

    private function expireSingleAttempt(int $attemptId, CarbonImmutable $nowUtc): bool
    {
        $attempt = PaymentAttempt::query()
            ->whereKey($attemptId)
            ->lockForUpdate()
            ->first();

        if (
            $attempt === null
            || $attempt->status !== PaymentStatus::Initiated
            || $attempt->is_active !== 1
            || $attempt->expires_at->gt($nowUtc)
        ) {
            return false;
        }

        $affected = DB::table('payment_attempts')
            ->where('id', $attemptId)
            ->where('status', PaymentStatus::Initiated->value)
            ->where('is_active', 1)
            ->where('expires_at', '<=', $nowUtc)
            ->update([
                'status' => PaymentStatus::Expired->value,
                'is_active' => null,
                'completed_at' => $nowUtc,
                'failure_reason' => 'attempt_expired',
                'updated_at' => $nowUtc,
            ]);

        return $affected === 1;
    }

    private function recordHeartbeat(CarbonImmutable $nowUtc): void
    {
        try {
            Cache::put(self::HEARTBEAT_CACHE_KEY, $nowUtc->toIso8601String(), $nowUtc->addDay());
        } catch (Throwable $exception) {
            Log::warning('scheduler.heartbeat_failed', [
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
