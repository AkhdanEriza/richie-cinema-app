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
}
