<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Enums\SeatState;
use App\Http\Resources\SeatStateResource;
use App\Http\Resources\ShowtimeResource;
use App\Models\Booking;
use App\Models\Showtime;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class GetShowtimeSeatMap
{
    /**
     * @return array{
     *     showtime: array{
     *         ulid: string,
     *         starts_at: string,
     *         ends_at: string,
     *         price_per_seat: int,
     *         is_bookable: bool,
     *         film: array{
     *             slug: string,
     *             title: string,
     *             age_rating: string,
     *             duration_minutes: int,
     *             poster_url: string|null,
     *         },
     *         cinema: array{
     *             slug: string,
     *             name: string,
     *             city: string,
     *         },
     *     },
     *     studio: array{
     *         name: string,
     *         type: string,
     *         grid_rows: int,
     *         grid_cols: int,
     *         row_labels: list<string>,
     *     },
     *     seats: list<array{label: string, row: int, col: int, state: string}>,
     *     max_seats: int,
     *     price_per_seat: int,
     *     is_bookable: bool,
     *     seat_hold_minutes: int,
     *     booking_close_minutes_before: int,
     *     poll_interval_seconds: int,
     *     pending_booking: Closure(): (array{ulid: string}|null),
     * }
     */
    public function handle(string $showtimeUlid, ?User $user): array
    {
        $nowUtc = CarbonImmutable::now('UTC');

        $showtime = Showtime::query()
            ->where('ulid', $showtimeUlid)
            ->with([
                'film' => static fn (BelongsTo $query) => $query->select([
                    'id',
                    'slug',
                    'title',
                    'age_rating',
                    'duration_minutes',
                    'poster_path',
                ]),
                'cinema' => static fn (BelongsTo $query) => $query->select([
                    'id',
                    'slug',
                    'name',
                    'city',
                    'is_enabled',
                ]),
                'studio' => static fn (BelongsTo $query) => $query->select([
                    'id',
                    'cinema_id',
                    'name',
                    'type',
                    'grid_rows',
                    'grid_cols',
                ]),
            ])
            ->firstOrFail();

        $film = $showtime->film;
        $cinema = $showtime->cinema;
        $studio = $showtime->studio;

        if ($film === null || $cinema === null || ! $cinema->is_enabled || $studio === null) {
            throw (new ModelNotFoundException)->setModel(Showtime::class, [$showtimeUlid]);
        }

        $seatRows = DB::table('seats')
            ->leftJoin('booking_seats', static function (JoinClause $join) use ($showtime): void {
                $join->on('booking_seats.seat_id', '=', 'seats.id')
                    ->where('booking_seats.showtime_id', '=', $showtime->id)
                    ->where('booking_seats.is_active', '=', 1);
            })
            ->leftJoin('bookings', 'bookings.id', '=', 'booking_seats.booking_id')
            ->where('seats.studio_id', '=', $studio->id)
            ->orderBy('seats.grid_row')
            ->orderBy('seats.grid_col')
            ->select([
                'seats.row_label',
                'seats.number',
                'seats.grid_row',
                'seats.grid_col',
                'seats.is_enabled',
                'booking_seats.expires_at as claim_expires_at',
                'bookings.status as booking_status',
                'bookings.user_id as booking_user_id',
                'bookings.expires_at as booking_expires_at',
            ])
            ->get();

        $seats = [];
        $rowLabelsByRow = [];

        foreach ($seatRows as $row) {
            $gridRow = (int) $row->grid_row;
            $gridCol = (int) $row->grid_col;
            $rowLabel = (string) $row->row_label;

            if (! isset($rowLabelsByRow[$gridRow])) {
                $rowLabelsByRow[$gridRow] = $rowLabel;
            }

            $state = $this->resolveSeatState(
                isEnabled: (bool) $row->is_enabled,
                bookingStatus: is_string($row->booking_status) ? $row->booking_status : null,
                bookingUserId: $row->booking_user_id !== null ? (int) $row->booking_user_id : null,
                claimExpiresAt: is_string($row->claim_expires_at) ? $row->claim_expires_at : null,
                bookingExpiresAt: is_string($row->booking_expires_at) ? $row->booking_expires_at : null,
                viewer: $user,
                nowUtc: $nowUtc,
            );

            $seats[] = SeatStateResource::format(
                label: $rowLabel.(int) $row->number,
                row: $gridRow,
                col: $gridCol,
                state: $state,
            );
        }

        $rowLabels = [];
        for ($r = 1; $r <= $studio->grid_rows; $r++) {
            $rowLabels[] = $rowLabelsByRow[$r] ?? '';
        }

        $isBookable = ShowtimeResource::isBookable($showtime->starts_at, $nowUtc);
        $posterUrl = is_string($film->poster_path) && str_starts_with($film->poster_path, '/images/posters/')
            ? $film->poster_path
            : null;

        return [
            'showtime' => [
                'ulid' => $showtime->ulid,
                'starts_at' => (string) $showtime->starts_at->utc()->toIso8601String(),
                'ends_at' => (string) $showtime->ends_at->utc()->toIso8601String(),
                'price_per_seat' => $showtime->price_per_seat,
                'is_bookable' => $isBookable,
                'film' => [
                    'slug' => $film->slug,
                    'title' => $film->title,
                    'age_rating' => $film->age_rating->value,
                    'duration_minutes' => $film->duration_minutes,
                    'poster_url' => $posterUrl,
                ],
                'cinema' => [
                    'slug' => $cinema->slug,
                    'name' => $cinema->name,
                    'city' => $cinema->city,
                ],
            ],
            'studio' => [
                'name' => $studio->name,
                'type' => $studio->type->value,
                'grid_rows' => $studio->grid_rows,
                'grid_cols' => $studio->grid_cols,
                'row_labels' => $rowLabels,
            ],
            'seats' => $seats,
            'max_seats' => (int) config('richie_cinema.max_seats_per_booking', 6),
            'price_per_seat' => $showtime->price_per_seat,
            'is_bookable' => $isBookable,
            'seat_hold_minutes' => (int) config('richie_cinema.seat_hold_minutes', 10),
            'booking_close_minutes_before' => (int) config('richie_cinema.booking_close_minutes_before', 10),
            'poll_interval_seconds' => (int) config('richie_cinema.seat_poll_interval_seconds', 10),
            // Evaluated lazily so Inertia partial reloads for `seats` skip this query.
            'pending_booking' => static function () use ($showtime, $nowUtc, $user): ?array {
                if ($user === null) {
                    return null;
                }

                $pending = Booking::query()
                    ->where('user_id', $user->id)
                    ->where('showtime_id', $showtime->id)
                    ->where('status', BookingStatus::PendingPayment->value)
                    ->where('is_pending', 1)
                    ->where('expires_at', '>', $nowUtc)
                    ->first(['ulid']);

                return $pending !== null ? ['ulid' => $pending->ulid] : null;
            },
        ];
    }

    private function resolveSeatState(
        bool $isEnabled,
        ?string $bookingStatus,
        ?int $bookingUserId,
        ?string $claimExpiresAt,
        ?string $bookingExpiresAt,
        ?User $viewer,
        CarbonImmutable $nowUtc,
    ): SeatState {
        if (! $isEnabled) {
            return SeatState::Unavailable;
        }

        if ($bookingStatus === BookingStatus::Paid->value) {
            return SeatState::Sold;
        }

        if ($bookingStatus === BookingStatus::PendingPayment->value) {
            $rawExpiry = $claimExpiresAt ?? $bookingExpiresAt;
            $expiresAt = $rawExpiry !== null ? CarbonImmutable::parse($rawExpiry, 'UTC')->utc() : null;

            if ($expiresAt === null || $expiresAt->lte($nowUtc)) {
                return SeatState::Available;
            }

            if ($viewer !== null && $bookingUserId === $viewer->id) {
                return SeatState::Mine;
            }

            return SeatState::Held;
        }

        return SeatState::Available;
    }
}
