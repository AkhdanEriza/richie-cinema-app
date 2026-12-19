<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Enums\AuditCategory;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\CannotCancelPaidBooking;
use App\Models\Booking;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CancelBooking
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(User $user, string $bookingUlid, ?Request $request = null): Booking
    {
        /** @var array{booking: Booking, cancelled: bool} $outcome */
        $outcome = DB::transaction(static function () use ($user, $bookingUlid): array {
            $booking = Booking::query()
                ->ownedBy($user)
                ->where('ulid', $bookingUlid)
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->status === BookingStatus::Paid) {
                throw CannotCancelPaidBooking::create($booking->ulid);
            }

            if ($booking->status !== BookingStatus::PendingPayment) {
                return ['booking' => $booking, 'cancelled' => false];
            }

            $nowUtc = CarbonImmutable::now('UTC');

            $affected = DB::table('bookings')
                ->where('id', $booking->id)
                ->where('status', BookingStatus::PendingPayment->value)
                ->update([
                    'status' => BookingStatus::Cancelled->value,
                    'is_pending' => null,
                    'cancelled_at' => $nowUtc,
                    'updated_at' => $nowUtc,
                ]);

            if ($affected === 1) {
                DB::table('booking_seats')
                    ->where('booking_id', $booking->id)
                    ->where('is_active', 1)
                    ->update([
                        'is_active' => null,
                        'released_at' => $nowUtc,
                        'updated_at' => $nowUtc,
                    ]);

                DB::table('payment_attempts')
                    ->where('booking_id', $booking->id)
                    ->where('status', PaymentStatus::Initiated->value)
                    ->where('is_active', 1)
                    ->update([
                        'status' => PaymentStatus::Expired->value,
                        'is_active' => null,
                        'completed_at' => $nowUtc,
                        'failure_reason' => 'booking_cancelled',
                        'updated_at' => $nowUtc,
                    ]);
            }

            $booking->refresh();

            return ['booking' => $booking, 'cancelled' => $affected === 1];
        }, 3);

        $booking = $outcome['booking'];

        if ($outcome['cancelled']) {
            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.booking_cancelled',
                actor: $user,
                subjectType: Booking::class,
                subjectId: $booking->id,
                cinemaId: $booking->cinema_id,
                request: $request,
                metadata: [
                    'booking_ulid' => $booking->ulid,
                    'seat_count' => $booking->seat_count,
                ],
            );
        }

        return $booking;
    }
}
