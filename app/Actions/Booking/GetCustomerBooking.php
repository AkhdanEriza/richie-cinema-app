<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class GetCustomerBooking
{
    public function __construct(
        private readonly ExpireBookings $expireBookings,
    ) {}

    /**
     * @return array{
     *     booking: array<string, mixed>,
     *     seat_hold_minutes: int,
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
        ]);

        return [
            'booking' => BookingResource::format($booking, $nowUtc),
            'seat_hold_minutes' => (int) config('richie_cinema.seat_hold_minutes', 10),
        ];
    }
}
