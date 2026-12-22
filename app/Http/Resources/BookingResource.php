<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Booking
 */
final class BookingResource extends JsonResource
{
    public function __construct(
        Booking $resource,
        private readonly ?CarbonImmutable $referenceNowUtc = null,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array{
     *     ulid: string,
     *     code: string,
     *     status: string,
     *     seat_count: int,
     *     unit_price: int,
     *     total_amount: int,
     *     expires_at: string,
     *     paid_at: string|null,
     *     cancelled_at: string|null,
     *     expired_at: string|null,
     *     seats: list<string>,
     *     showtime: array{
     *         ulid: string,
     *         starts_at: string,
     *         ends_at: string,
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
     *         studio: array{
     *             name: string,
     *             type: string,
     *         },
     *     },
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var Booking $booking */
        $booking = $this->resource;

        return self::format($booking, $this->referenceNowUtc);
    }

    /**
     * @return array{
     *     ulid: string,
     *     code: string,
     *     status: string,
     *     seat_count: int,
     *     unit_price: int,
     *     total_amount: int,
     *     expires_at: string,
     *     paid_at: string|null,
     *     cancelled_at: string|null,
     *     expired_at: string|null,
     *     seats: list<string>,
     *     showtime: array{
     *         ulid: string,
     *         starts_at: string,
     *         ends_at: string,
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
     *         studio: array{
     *             name: string,
     *             type: string,
     *         },
     *     },
     * }
     */
    public static function format(Booking $booking, ?CarbonImmutable $referenceNowUtc = null): array
    {
        $nowUtc = ($referenceNowUtc ?? CarbonImmutable::now('UTC'))->utc();
        $showtime = $booking->showtime;
        $film = $showtime?->film;
        $cinema = $showtime?->cinema;
        $studio = $showtime?->studio;

        $seatLabels = [];
        foreach ($booking->bookingSeats as $bookingSeat) {
            $seat = $bookingSeat->seat;

            if ($seat !== null) {
                $seatLabels[] = $seat->row_label.$seat->number;
            }
        }
        sort($seatLabels, SORT_NATURAL);

        $isBookable = $showtime !== null
            && ! $showtime->trashed()
            && $film !== null
            && ! $film->trashed()
            && $cinema !== null
            && $cinema->is_enabled
            && ShowtimeResource::isBookable($showtime->starts_at, $nowUtc);

        $posterUrl = is_string($film?->poster_path) && str_starts_with($film->poster_path, '/images/posters/')
            ? $film->poster_path
            : null;

        return [
            'ulid' => $booking->ulid,
            'code' => $booking->code,
            'status' => $booking->status->value,
            'seat_count' => $booking->seat_count,
            'unit_price' => $booking->unit_price,
            'total_amount' => $booking->total_amount,
            'expires_at' => (string) $booking->expires_at->utc()->toIso8601String(),
            'paid_at' => $booking->paid_at !== null ? (string) $booking->paid_at->utc()->toIso8601String() : null,
            'cancelled_at' => $booking->cancelled_at !== null ? (string) $booking->cancelled_at->utc()->toIso8601String() : null,
            'expired_at' => $booking->expired_at !== null ? (string) $booking->expired_at->utc()->toIso8601String() : null,
            'seats' => $seatLabels,
            'showtime' => [
                'ulid' => $showtime !== null ? $showtime->ulid : '',
                'starts_at' => $showtime !== null ? (string) $showtime->starts_at->utc()->toIso8601String() : '',
                'ends_at' => $showtime !== null ? (string) $showtime->ends_at->utc()->toIso8601String() : '',
                'is_bookable' => $isBookable,
                'film' => [
                    'slug' => $film !== null ? $film->slug : '',
                    'title' => $film !== null ? $film->title : '',
                    'age_rating' => $film !== null ? $film->age_rating->value : 'SU',
                    'duration_minutes' => $film !== null ? $film->duration_minutes : 0,
                    'poster_url' => $posterUrl,
                ],
                'cinema' => [
                    'slug' => $cinema !== null ? $cinema->slug : '',
                    'name' => $cinema !== null ? $cinema->name : '',
                    'city' => $cinema !== null ? $cinema->city : '',
                ],
                'studio' => [
                    'name' => $studio !== null ? $studio->name : '',
                    'type' => $studio !== null ? $studio->type->value : 'regular',
                ],
            ],
        ];
    }

    /**
     * Format a booking row hydrated with joined showtime/film/cinema/studio columns
     * and eager-loaded bookingSeats joined with seats.
     *
     * @return array{
     *     ulid: string,
     *     code: string,
     *     status: string,
     *     seat_count: int,
     *     unit_price: int,
     *     total_amount: int,
     *     expires_at: string,
     *     paid_at: string|null,
     *     cancelled_at: string|null,
     *     expired_at: string|null,
     *     seats: list<string>,
     *     showtime: array{
     *         ulid: string,
     *         starts_at: string,
     *         ends_at: string,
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
     *         studio: array{
     *             name: string,
     *             type: string,
     *         },
     *     },
     * }
     */
    public static function formatFromJoinedRow(Booking $booking, ?CarbonImmutable $referenceNowUtc = null): array
    {
        $nowUtc = ($referenceNowUtc ?? CarbonImmutable::now('UTC'))->utc();

        $seatLabels = [];
        foreach ($booking->bookingSeats as $bookingSeat) {
            $rowLabel = $bookingSeat->getAttribute('row_label');
            $number = $bookingSeat->getAttribute('number');

            if (is_string($rowLabel) && is_numeric($number)) {
                $seatLabels[] = $rowLabel.(int) $number;
            }
        }
        sort($seatLabels, SORT_NATURAL);

        $rawStartsAt = $booking->getAttribute('showtime_starts_at');
        $rawEndsAt = $booking->getAttribute('showtime_ends_at');
        $startsAt = is_string($rawStartsAt) ? CarbonImmutable::parse($rawStartsAt, 'UTC') : null;
        $endsAt = is_string($rawEndsAt) ? CarbonImmutable::parse($rawEndsAt, 'UTC') : null;

        $showtimeDeletedAt = $booking->getAttribute('showtime_deleted_at');
        $filmDeletedAt = $booking->getAttribute('film_deleted_at');
        $cinemaIsEnabled = (bool) $booking->getAttribute('cinema_is_enabled');

        $isBookable = $showtimeDeletedAt === null
            && $filmDeletedAt === null
            && $cinemaIsEnabled
            && $startsAt !== null
            && ShowtimeResource::isBookable($startsAt, $nowUtc);

        $rawPosterPath = $booking->getAttribute('film_poster_path');
        $posterUrl = is_string($rawPosterPath) && str_starts_with($rawPosterPath, '/images/posters/')
            ? $rawPosterPath
            : null;

        $rawShowtimeUlid = $booking->getAttribute('showtime_ulid');
        $rawFilmSlug = $booking->getAttribute('film_slug');
        $rawFilmTitle = $booking->getAttribute('film_title');
        $rawFilmAgeRating = $booking->getAttribute('film_age_rating');
        $rawFilmDuration = $booking->getAttribute('film_duration_minutes');
        $rawCinemaSlug = $booking->getAttribute('cinema_slug');
        $rawCinemaName = $booking->getAttribute('cinema_name');
        $rawCinemaCity = $booking->getAttribute('cinema_city');
        $rawStudioName = $booking->getAttribute('studio_name');
        $rawStudioType = $booking->getAttribute('studio_type');

        return [
            'ulid' => $booking->ulid,
            'code' => $booking->code,
            'status' => $booking->status->value,
            'seat_count' => $booking->seat_count,
            'unit_price' => $booking->unit_price,
            'total_amount' => $booking->total_amount,
            'expires_at' => (string) $booking->expires_at->utc()->toIso8601String(),
            'paid_at' => $booking->paid_at !== null ? (string) $booking->paid_at->utc()->toIso8601String() : null,
            'cancelled_at' => $booking->cancelled_at !== null ? (string) $booking->cancelled_at->utc()->toIso8601String() : null,
            'expired_at' => $booking->expired_at !== null ? (string) $booking->expired_at->utc()->toIso8601String() : null,
            'seats' => $seatLabels,
            'showtime' => [
                'ulid' => is_string($rawShowtimeUlid) ? $rawShowtimeUlid : '',
                'starts_at' => $startsAt !== null ? (string) $startsAt->utc()->toIso8601String() : '',
                'ends_at' => $endsAt !== null ? (string) $endsAt->utc()->toIso8601String() : '',
                'is_bookable' => $isBookable,
                'film' => [
                    'slug' => is_string($rawFilmSlug) ? $rawFilmSlug : '',
                    'title' => is_string($rawFilmTitle) ? $rawFilmTitle : '',
                    'age_rating' => is_string($rawFilmAgeRating) ? $rawFilmAgeRating : 'SU',
                    'duration_minutes' => is_numeric($rawFilmDuration) ? (int) $rawFilmDuration : 0,
                    'poster_url' => $posterUrl,
                ],
                'cinema' => [
                    'slug' => is_string($rawCinemaSlug) ? $rawCinemaSlug : '',
                    'name' => is_string($rawCinemaName) ? $rawCinemaName : '',
                    'city' => is_string($rawCinemaCity) ? $rawCinemaCity : '',
                ],
                'studio' => [
                    'name' => is_string($rawStudioName) ? $rawStudioName : '',
                    'type' => is_string($rawStudioType) ? $rawStudioType : 'regular',
                ],
            ],
        ];
    }
}
