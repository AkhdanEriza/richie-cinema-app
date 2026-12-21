<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Http\Resources\BookingResource;
use App\Http\Resources\PaymentAttemptResource;
use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class GetCustomerBooking
{
    public function __construct(
        private readonly ExpireBookings $expireBookings,
    ) {}

    /**
     * @return array{
     *     booking: array<string, mixed>,
     *     seat_hold_minutes: int,
     *     active_payment: array<string, mixed>|null,
     *     payment_methods: list<string>,
     * }
     */
    public function handle(Booking $booking): array
    {
        $nowUtc = CarbonImmutable::now('UTC');

        if ($booking->status === BookingStatus::PendingPayment && $booking->expires_at->lte($nowUtc)) {
            $this->expireBookings->expireBooking($booking->id, $nowUtc);
            $booking->refresh();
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
            'activePaymentAttempt' => static fn (HasOne $query) => $query->select([
                'id',
                'ulid',
                'booking_id',
                'method',
                'status',
                'amount',
                'is_active',
                'expires_at',
                'completed_at',
                'gateway_reference',
                'failure_reason',
            ]),
        ]);

        $activeAttempt = $booking->activePaymentAttempt;

        if (
            $booking->status === BookingStatus::PendingPayment
            && $activeAttempt !== null
            && $activeAttempt->expires_at->lte($nowUtc)
        ) {
            $this->expireBookings->expireAttempt($activeAttempt->id, $nowUtc);
            $activeAttempt = null;
        }

        return [
            'booking' => BookingResource::format($booking, $nowUtc),
            'seat_hold_minutes' => (int) config('richie_cinema.seat_hold_minutes', 10),
            'active_payment' => $activeAttempt !== null ? PaymentAttemptResource::format($activeAttempt, $nowUtc) : null,
            'payment_methods' => array_map(
                static fn (PaymentMethod $method): string => $method->value,
                PaymentMethod::cases(),
            ),
        ];
    }
}
