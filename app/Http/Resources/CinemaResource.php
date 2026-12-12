<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Cinema;
use App\Models\Studio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Cinema
 */
final class CinemaResource extends JsonResource
{
    /**
     * @return array{
     *     slug: string,
     *     name: string,
     *     city: string,
     *     address: string,
     *     phone: string|null,
     *     studios: list<array{name: string, type: string, seat_count: int}>,
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var Cinema $cinema */
        $cinema = $this->resource;

        return self::formatCinema($cinema);
    }

    /**
     * @return array{
     *     slug: string,
     *     name: string,
     *     city: string,
     *     address: string,
     *     phone: string|null,
     *     studios: list<array{name: string, type: string, seat_count: int}>,
     * }
     */
    public static function formatCinema(Cinema $cinema): array
    {
        /** @var list<array{name: string, type: string, seat_count: int}> $studios */
        $studios = [];
        if ($cinema->relationLoaded('studios')) {
            $studios = array_values($cinema->studios
                ->sortBy('name')
                ->values()
                ->map(static function (Studio $studio): array {
                    $seatCountAttr = $studio->getAttribute('seat_count');
                    $seatCount = is_numeric($seatCountAttr)
                        ? (int) $seatCountAttr
                        : (is_numeric($studio->getAttribute('seats_count')) ? (int) $studio->getAttribute('seats_count') : 0);

                    return [
                        'name' => $studio->name,
                        'type' => $studio->type->value,
                        'seat_count' => max(0, $seatCount),
                    ];
                })
                ->all());
        }

        return [
            'slug' => $cinema->slug,
            'name' => $cinema->name,
            'city' => $cinema->city,
            'address' => $cinema->address,
            'phone' => $cinema->phone,
            'studios' => $studios,
        ];
    }
}
