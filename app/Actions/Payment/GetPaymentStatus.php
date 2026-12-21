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

final class GetPaymentStatus
{
    public function __construct(
        private readonly ExpireBookings $expireBookings,
    ) {}

    /**
     * @return array{
     *     payment: array<string, mixed>,
     *     booking: array<string, mixed>,
     *     poll_interval_seconds: int,
     *     max_poll_seconds: int,
     * }
     */
    public function handle(Booking $booking, PaymentAttempt $paymentAttempt): array
    {
        $nowUtc = CarbonImmutable::now('UTC');

        if ($booking->status === BookingStatus::PendingPayment && $booking->expires_at->lte($nowUtc)) {
            $this->expireBookings->expireBooking($booking->id, $nowUtc);
            $booking->refresh();
            $paymentAttempt->refresh();
        } elseif ($paymentAttempt->status === PaymentStatus::Initiated && $paymentAttempt->expires_at->lte($nowUtc)) {
            $this->expireBookings->expireAttempt($paymentAttempt->id, $nowUtc);
            $paymentAttempt->refresh();
        }

        $booking->load([
            'showtime' => static fn (BelongsTo $query) => $query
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
            'showtime.film' => static fn (BelongsTo $query) => $query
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
            'showtime.cinema' => static fn (BelongsTo $query) => $query->select([
                'id',
                'slug',
                'name',
                'city',
                'is_enabled',
            ]),
            'showtime.studio' => static fn (BelongsTo $query) => $query->select([
                'id',
                'name',
                'type',
            ]),
            'bookingSeats' => static fn (HasMany $query) => $query->select([
                'id',
                'booking_id',
                'seat_id',
            ]),
            'bookingSeats.seat' => static fn (BelongsTo $query) => $query->select([
                'id',
                'row_label',
                'number',
            ]),
        ]);

        return [
            'payment' => PaymentAttemptResource::format($paymentAttempt, $nowUtc),
            'booking' => BookingResource::format($booking, $nowUtc),
            'poll_interval_seconds' => (int) config('richie_cinema.payment_status_poll_seconds', 2),
            'max_poll_seconds' => 60,
        ];
    }
}
