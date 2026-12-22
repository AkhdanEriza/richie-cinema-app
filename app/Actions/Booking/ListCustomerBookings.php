<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ListCustomerBookings
{
    private const int PER_PAGE = 10;

    /**
     * @param  array{
     *     status: string|null,
     *     page: int,
     * }  $filters
     * @return array{
     *     bookings: array{
     *         data: list<array<string, mixed>>,
     *         meta: array{page: int, per_page: int, total: int, last_page: int},
     *     },
     *     filters: array{
     *         status: string|null,
     *     },
     * }
     */
    public function handle(User $user, array $filters): array
    {
        $nowUtc = CarbonImmutable::now('UTC');

        $rawStatus = $filters['status'];
        $activeStatus = $rawStatus !== null ? BookingStatus::tryFrom($rawStatus)?->value : null;
        $page = $filters['page'] >= 1 ? $filters['page'] : 1;

        $query = Booking::query()
            ->ownedBy($user)
            ->join('showtimes', 'showtimes.id', '=', 'bookings.showtime_id')
            ->join('films', 'films.id', '=', 'showtimes.film_id')
            ->join('cinemas', 'cinemas.id', '=', 'showtimes.cinema_id')
            ->join('studios', 'studios.id', '=', 'showtimes.studio_id')
            ->select([
                'bookings.id',
                'bookings.ulid',
                'bookings.code',
                'bookings.status',
                'bookings.seat_count',
                'bookings.unit_price',
                'bookings.total_amount',
                'bookings.expires_at',
                'bookings.paid_at',
                'bookings.cancelled_at',
                'bookings.expired_at',
                'bookings.created_at',
                'showtimes.ulid as showtime_ulid',
                'showtimes.starts_at as showtime_starts_at',
                'showtimes.ends_at as showtime_ends_at',
                'showtimes.deleted_at as showtime_deleted_at',
                'films.slug as film_slug',
                'films.title as film_title',
                'films.age_rating as film_age_rating',
                'films.duration_minutes as film_duration_minutes',
                'films.poster_path as film_poster_path',
                'films.deleted_at as film_deleted_at',
                'cinemas.slug as cinema_slug',
                'cinemas.name as cinema_name',
                'cinemas.city as cinema_city',
                'cinemas.is_enabled as cinema_is_enabled',
                'studios.name as studio_name',
                'studios.type as studio_type',
            ])
            ->with([
                'bookingSeats' => static fn (HasMany $relation) => $relation
                    ->join('seats', 'seats.id', '=', 'booking_seats.seat_id')
                    ->select([
                        'booking_seats.id',
                        'booking_seats.booking_id',
                        'seats.row_label',
                        'seats.number',
                    ]),
            ]);

        if ($activeStatus !== null) {
            $query->where('bookings.status', $activeStatus);
        }

        $paginator = $query
            ->orderByDesc('bookings.created_at')
            ->orderByDesc('bookings.id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);

        $items = array_values(
            $paginator->getCollection()
                ->map(static fn (Booking $booking): array => BookingResource::formatFromJoinedRow($booking, $nowUtc))
                ->all(),
        );

        return [
            'bookings' => [
                'data' => $items,
                'meta' => [
                    'page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ],
            ],
            'filters' => [
                'status' => $activeStatus,
            ],
        ];
    }
}
