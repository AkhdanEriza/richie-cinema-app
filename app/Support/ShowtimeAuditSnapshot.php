<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Showtime;

final class ShowtimeAuditSnapshot
{
    /**
     * @return array<string, mixed>
     */
    public static function of(Showtime $showtime): array
    {
        return [
            'ulid' => $showtime->ulid,
            'cinema_id' => $showtime->cinema_id,
            'studio_id' => $showtime->studio_id,
            'film_id' => $showtime->film_id,
            'starts_at' => $showtime->starts_at->utc()->toIso8601String(),
            'ends_at' => $showtime->ends_at->utc()->toIso8601String(),
            'price_per_seat' => $showtime->price_per_seat,
        ];
    }
}
