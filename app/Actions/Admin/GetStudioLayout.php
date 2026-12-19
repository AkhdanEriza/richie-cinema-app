<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Http\Resources\Admin\AdminStudioResource;
use App\Models\BookingSeat;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use Illuminate\Database\Eloquent\Builder;

final class GetStudioLayout
{
    /**
     * @return array{
     *     studio: array<string, mixed>,
     *     seats: list<array{
     *         row_label: string,
     *         number: int,
     *         grid_row: int,
     *         grid_col: int,
     *         is_enabled: bool,
     *         has_active_claim: bool,
     *         has_booking_history: bool,
     *     }>,
     * }
     */
    public function handle(Studio $studio): array
    {
        $studio->loadMissing('cinema');

        $now = now()->utc();

        $upcomingShowtimesCount = Showtime::query()
            ->where('studio_id', $studio->id)
            ->where('starts_at', '>=', $now)
            ->count();

        $seats = Seat::query()
            ->where('studio_id', $studio->id)
            ->orderBy('grid_row')
            ->orderBy('grid_col')
            ->get();

        $activeClaimSeatIds = array_flip(
            BookingSeat::query()
                ->where('studio_id', $studio->id)
                ->where('is_active', 1)
                ->where(static function (Builder $query) use ($now): void {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', $now);
                })
                ->whereHas('showtime', static function (Builder $showtime) use ($now): void {
                    $showtime->where('ends_at', '>=', $now);
                })
                ->distinct()
                ->pluck('seat_id')
                ->all(),
        );

        $historicalSeatIds = array_flip(
            BookingSeat::query()
                ->where('studio_id', $studio->id)
                ->distinct()
                ->pluck('seat_id')
                ->all(),
        );

        return [
            'studio' => [
                ...(new AdminStudioResource($studio))->resolve(),
                'upcoming_showtimes_count' => $upcomingShowtimesCount,
                'has_upcoming_showtimes' => $upcomingShowtimesCount > 0,
            ],
            'seats' => array_values(
                $seats
                    ->map(static fn (Seat $seat): array => [
                        'row_label' => $seat->row_label,
                        'number' => $seat->number,
                        'grid_row' => $seat->grid_row,
                        'grid_col' => $seat->grid_col,
                        'is_enabled' => $seat->is_enabled,
                        'has_active_claim' => isset($activeClaimSeatIds[$seat->id]),
                        'has_booking_history' => isset($historicalSeatIds[$seat->id]),
                    ])
                    ->all(),
            ),
        ];
    }
}
