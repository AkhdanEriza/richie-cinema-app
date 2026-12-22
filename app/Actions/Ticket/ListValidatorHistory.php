<?php

declare(strict_types=1);

namespace App\Actions\Ticket;

use App\Authorization\CinemaScope;
use App\Enums\TicketValidationOutcome;
use App\Models\Cinema;
use App\Models\TicketValidation;
use App\Models\User;
use App\Rules\DateWib;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ListValidatorHistory
{
    public function resolveCinema(CinemaScope $scope): Cinema
    {
        return Cinema::query()
            ->where('id', $scope->cinemaId())
            ->select(['id', 'slug', 'name', 'city'])
            ->firstOrFail();
    }

    /**
     * @return Collection<int, TicketValidation>
     */
    public function recentForDashboard(User $validator, CinemaScope $scope, int $limit = 20): Collection
    {
        return $this->baseQuery($validator, $scope)
            ->limit(max(1, min(50, $limit)))
            ->get();
    }

    /**
     * @return LengthAwarePaginator<int, TicketValidation>
     */
    public function paginateHistory(
        User $validator,
        CinemaScope $scope,
        ?string $dateWib,
        ?TicketValidationOutcome $outcome,
        int $perPage = 20,
        int $page = 1,
    ): LengthAwarePaginator {
        $query = $this->baseQuery($validator, $scope);

        if ($dateWib !== null) {
            $parsedDate = DateWib::parse($dateWib);

            if ($parsedDate !== null) {
                $query->whereBetween('attempted_at', [
                    $parsedDate->startOfDay()->utc(),
                    $parsedDate->endOfDay()->utc(),
                ]);
            }
        }

        if ($outcome !== null) {
            $query->where('outcome', $outcome->value);
        }

        return $query->paginate(
            perPage: max(1, min(50, $perPage)),
            page: max(1, $page),
        );
    }

    /**
     * @return Builder<TicketValidation>
     */
    private function baseQuery(User $validator, CinemaScope $scope): Builder
    {
        return TicketValidation::query()
            ->forScope($scope)
            ->where('validator_user_id', $validator->id)
            ->select(['id', 'ticket_id', 'validator_user_id', 'cinema_id', 'outcome', 'attempted_at'])
            ->with([
                'ticket' => static fn (BelongsTo $query) => $query->select(['id', 'booking_seat_id']),
                'ticket.bookingSeat' => static fn (BelongsTo $query) => $query->select(['id', 'booking_id', 'seat_id']),
                'ticket.bookingSeat.seat' => static fn (BelongsTo $query) => $query->select(['id', 'row_label', 'number']),
                'ticket.bookingSeat.booking' => static fn (BelongsTo $query) => $query->select(['id', 'showtime_id']),
                'ticket.bookingSeat.booking.showtime' => static fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'film_id', 'studio_id', 'starts_at']),
                'ticket.bookingSeat.booking.showtime.film' => static fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'title']),
                'ticket.bookingSeat.booking.showtime.studio' => static fn (BelongsTo $query) => $query->select(['id', 'name', 'type']),
            ])
            ->orderByDesc('attempted_at')
            ->orderByDesc('id');
    }
}
