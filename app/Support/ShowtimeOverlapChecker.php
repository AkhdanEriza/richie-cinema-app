<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Showtime;
use Carbon\CarbonImmutable;

final class ShowtimeOverlapChecker
{
    public function findConflict(
        int $studioId,
        CarbonImmutable $startsAtUtc,
        CarbonImmutable $endsAtUtc,
        ?int $ignoreShowtimeId = null,
    ): ?Showtime {
        $configuredGap = config('richie_cinema.showtime_cleaning_gap_minutes', 15);
        $gapMinutes = is_int($configuredGap) ? $configuredGap : 15;

        $query = Showtime::query()
            ->where('studio_id', $studioId)
            ->where('starts_at', '<', $endsAtUtc->addMinutes($gapMinutes))
            ->where('ends_at', '>', $startsAtUtc->subMinutes($gapMinutes))
            ->orderBy('starts_at');

        if ($ignoreShowtimeId !== null) {
            $query->whereKeyNot($ignoreShowtimeId);
        }

        return $query->first();
    }
}
