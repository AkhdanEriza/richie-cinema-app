<?php

declare(strict_types=1);

namespace App\Actions\Payment;

use App\Actions\Booking\ExpireBookings;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Http\Resources\BookingResource;
use App\Http\Resources\PaymentAttemptResource;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class GetSimulatedGatewayPayment
{
    public function __construct(
        private readonly ExpireBookings $expireBookings,
    ) {}

    /**
     * @return array{
     *     payment: array<string, mixed>,
     *     booking: array<string, mixed>,
     *     can_simulate: bool,
     * }
     */
    public function handle(PaymentAttempt $paymentAttempt): array
    {
        $nowUtc = CarbonImmutable::now('UTC');
        $booking = $paymentAttempt->booking;
        assert($booking instanceof Booking);

        if ($booking->status === BookingStatus::PendingPayment && $booking->expires_at->lte($nowUtc)) {
            $this->expireBookings->expireBooking($booking->id, $nowUtc);
            $booking->refresh();
            $paymentAttempt->refresh();
        } elseif ($paymentAttempt->status === PaymentStatus::Initiated && $paymentAttempt->expires_at->lte($nowUtc)) {
            $this->expireBookings->expireAttempt($paymentAttempt->id, $nowUtc);
            $paymentAttempt->refresh();
        }

        $paymentAttempt->load([
            'booking' => static fn (BelongsTo $query) => $query->select([
                'id',
                'ulid',
                'code',
                'user_id',
                'cinema_id',
                'showtime_id',
                'status',
                'seat_count',
                'unit_price',
                'total_amount',
                'expires_at',
                'paid_at',
                'cancelled_at',
                'expired_at',
            ]),
            'booking.showtime' => static fn (BelongsTo $query) => $query
                ->withTrashed()
                ->select([
                    'id',
                    'ulid',
                    'cinema_id',
                    'studio_id',
                    'film_id',
                    'starts_at',
                    'ends_at',
                    'price_per_seat',
                    'deleted_at',
                ]),
            'booking.showtime.film' => static fn (BelongsTo $query) => $query
                ->withTrashed()
                ->select([
                    'id',
                    'slug',
                    'title',
                    'age_rating',
                    'duration_minutes',
                    'poster_path',
                    'deleted_at',
                ]),
            'booking.showtime.cinema' => static fn (BelongsTo $query) => $query->select([
                'id',
                'slug',
                'name',
                'city',
                'is_enabled',
            ]),
            'booking.showtime.studio' => static fn (BelongsTo $query) => $query->select([
                'id',
                'name',
                'type',
            ]),
            'booking.bookingSeats' => static fn (HasMany $query) => $query->select([
                'id',
                'booking_id',
                'seat_id',
            ]),
            'booking.bookingSeats.seat' => static fn (BelongsTo $query) => $query->select([
                'id',
                'row_label',
                'number',
            ]),
        ]);

        $loadedBooking = $paymentAttempt->booking;
        assert($loadedBooking instanceof Booking);

        $canSimulate = $paymentAttempt->status === PaymentStatus::Initiated
            && $paymentAttempt->expires_at->gt($nowUtc)
            && $loadedBooking->status === BookingStatus::PendingPayment
            && $loadedBooking->expires_at->gt($nowUtc);

        return [
            'payment' => PaymentAttemptResource::format($paymentAttempt, $nowUtc),
            'booking' => BookingResource::format($loadedBooking, $nowUtc),
            'can_simulate' => $canSimulate,
        ];
    }
}
