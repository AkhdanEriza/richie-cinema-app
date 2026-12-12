<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class ShowtimeSeatAvailability
{
    /**
     * @param  list<int>  $showtimeIds
     * @return array<int, array{available_seats: int, total_seats: int, is_almost_full: bool}>
     */
    public function forShowtimeIds(array $showtimeIds): array
    {
        $uniqueIds = array_values(array_unique(array_filter(
            $showtimeIds,
            static fn (int $id): bool => $id > 0,
        )));

        if ($uniqueIds === []) {
            return [];
        }

        $rows = DB::table('showtimes')
            ->select([
                'showtimes.id as showtime_id',
                DB::raw('(SELECT COUNT(*) FROM seats WHERE seats.studio_id = showtimes.studio_id AND seats.is_enabled = 1) AS total_seats'),
                DB::raw('(SELECT COUNT(*) FROM booking_seats WHERE booking_seats.showtime_id = showtimes.id AND booking_seats.is_active = 1 AND EXISTS (SELECT 1 FROM seats WHERE seats.id = booking_seats.seat_id AND seats.is_enabled = 1)) AS claimed_seats'),
            ])
            ->whereIn('showtimes.id', $uniqueIds)
            ->get();

        $availability = [];

        foreach ($rows as $row) {
            $showtimeId = (int) $row->showtime_id;
            $totalSeats = max(0, (int) $row->total_seats);
            $claimedSeats = max(0, (int) $row->claimed_seats);
            $availableSeats = max(0, $totalSeats - $claimedSeats);

            $availability[$showtimeId] = [
                'available_seats' => $availableSeats,
                'total_seats' => $totalSeats,
                'is_almost_full' => $totalSeats > 0
                    && $availableSeats > 0
                    && ($availableSeats * 100) < ($totalSeats * 15),
            ];
        }

        return $availability;
    }
}
