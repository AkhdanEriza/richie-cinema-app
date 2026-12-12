<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Showtime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Showtime
 */
final class ShowtimeResource extends JsonResource
{
    public function __construct(
        Showtime $resource,
        private readonly int $availableSeats = 0,
        private readonly bool $isAlmostFull = false,
        private readonly ?CarbonImmutable $referenceNowUtc = null,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array{
     *     ulid: string,
     *     starts_at: string,
     *     ends_at: string,
     *     price_per_seat: int,
     *     studio: array{name: string, type: string},
     *     cinema: array{slug: string, name: string},
     *     is_bookable: bool,
     *     available_seats: int,
     *     is_almost_full: bool,
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var Showtime $showtime */
        $showtime = $this->resource;

        return self::formatShowtime(
            showtime: $showtime,
            availableSeats: $this->availableSeats,
            isAlmostFull: $this->isAlmostFull,
            referenceNowUtc: $this->referenceNowUtc,
        );
    }

    /**
     * @return array{
     *     ulid: string,
     *     starts_at: string,
     *     ends_at: string,
     *     price_per_seat: int,
     *     studio: array{name: string, type: string},
     *     cinema: array{slug: string, name: string},
     *     is_bookable: bool,
     *     available_seats: int,
     *     is_almost_full: bool,
     * }
     */
    public static function formatShowtime(
        Showtime $showtime,
        int $availableSeats = 0,
        bool $isAlmostFull = false,
        ?CarbonImmutable $referenceNowUtc = null,
    ): array {
        $nowUtc = ($referenceNowUtc ?? CarbonImmutable::now('UTC'))->utc();
        $startsAtUtc = $showtime->starts_at->utc();
        $endsAtUtc = $showtime->ends_at->utc();

        $studio = $showtime->studio;
        $cinema = $showtime->cinema;

        return [
            'ulid' => $showtime->ulid,
            'starts_at' => (string) $startsAtUtc->toIso8601String(),
            'ends_at' => (string) $endsAtUtc->toIso8601String(),
            'price_per_seat' => $showtime->price_per_seat,
            'studio' => [
                'name' => $studio !== null ? $studio->name : '',
                'type' => $studio !== null ? $studio->type->value : 'regular',
            ],
            'cinema' => [
                'slug' => $cinema !== null ? $cinema->slug : '',
                'name' => $cinema !== null ? $cinema->name : '',
            ],
            'is_bookable' => self::isBookable($startsAtUtc, $nowUtc),
            'available_seats' => max(0, $availableSeats),
            'is_almost_full' => $isAlmostFull,
        ];
    }

    public static function isBookable(CarbonImmutable $startsAtUtc, CarbonImmutable $nowUtc): bool
    {
        $closeMinutes = (int) config('richie_cinema.booking_close_minutes_before', 10);

        return $startsAtUtc->utc()->subMinutes($closeMinutes)->gt($nowUtc->utc());
    }
}
