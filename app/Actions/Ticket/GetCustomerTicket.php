<?php

declare(strict_types=1);

namespace App\Actions\Ticket;

use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class GetCustomerTicket
{
    /**
     * @return array{
     *     ticket: array<string, mixed>,
     * }
     */
    public function handle(Ticket $ticket): array
    {
        $ticket->loadMissing([
            'bookingSeat' => static fn (BelongsTo $query) => $query->select([
                'id',
                'booking_id',
                'seat_id',
            ]),
            'bookingSeat.seat' => static fn (BelongsTo $query) => $query->select([
                'id',
                'row_label',
                'number',
            ]),
            'bookingSeat.booking' => static fn (BelongsTo $query) => $query->select([
                'id',
                'ulid',
                'code',
                'user_id',
                'cinema_id',
                'showtime_id',
                'status',
                'paid_at',
            ]),
            'bookingSeat.booking.showtime' => static fn (BelongsTo $query) => $query
                ->withTrashed()
                ->select([
                    'id',
                    'ulid',
                    'cinema_id',
                    'studio_id',
                    'film_id',
                    'starts_at',
                    'ends_at',
                    'deleted_at',
                ]),
            'bookingSeat.booking.showtime.film' => static fn (BelongsTo $query) => $query
                ->withTrashed()
                ->select([
                    'id',
                    'slug',
                    'title',
                    'age_rating',
                    'duration_minutes',
                    'poster_path',
                    'deleted_at',
                ]),
            'bookingSeat.booking.showtime.cinema' => static fn (BelongsTo $query) => $query->select([
                'id',
                'slug',
                'name',
                'city',
            ]),
            'bookingSeat.booking.showtime.studio' => static fn (BelongsTo $query) => $query->select([
                'id',
                'name',
                'type',
            ]),
        ]);

        return [
            'ticket' => TicketResource::format($ticket),
        ];
    }
}
