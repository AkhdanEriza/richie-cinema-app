<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Ticket
 */
final class TicketResource extends JsonResource
{
    public function __construct(
        Ticket $resource,
        private readonly ?int $validationWindowBeforeMinutes = null,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array{
     *     ulid: string,
     *     code: string,
     *     seat_label: string,
     *     status: string,
     *     used_at: string|null,
     *     validation_window_before_minutes: int,
     *     validation_window_starts_at: string,
     *     validation_window_ends_at: string,
     *     booking: array{
     *         ulid: string,
     *         code: string,
     *         paid_at: string|null,
     *     },
     *     showtime: array{
     *         ulid: string,
     *         starts_at: string,
     *         ends_at: string,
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
        /** @var Ticket $ticket */
        $ticket = $this->resource;

        return self::format($ticket, $this->validationWindowBeforeMinutes);
    }

    /**
     * @return array{
     *     ulid: string,
     *     code: string,
     *     seat_label: string,
     *     status: string,
     *     used_at: string|null,
     *     validation_window_before_minutes: int,
     *     validation_window_starts_at: string,
     *     validation_window_ends_at: string,
     *     booking: array{
     *         ulid: string,
     *         code: string,
     *         paid_at: string|null,
     *     },
     *     showtime: array{
     *         ulid: string,
     *         starts_at: string,
     *         ends_at: string,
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
    public static function format(Ticket $ticket, ?int $validationWindowBeforeMinutes = null): array
    {
        $windowMinutes = $validationWindowBeforeMinutes
            ?? (int) config('richie_cinema.ticket_validation_window_before_minutes', 60);

        $bookingSeat = $ticket->bookingSeat;
        $seat = $bookingSeat?->seat;
        $booking = $bookingSeat?->booking;
        $showtime = $booking?->showtime;
        $film = $showtime?->film;
        $cinema = $showtime?->cinema;
        $studio = $showtime?->studio;

        $posterUrl = is_string($film?->poster_path) && str_starts_with($film->poster_path, '/images/posters/')
            ? $film->poster_path
            : null;

        return [
            'ulid' => $ticket->ulid,
            'code' => $ticket->code,
            'seat_label' => $seat !== null ? $seat->row_label.$seat->number : '',
            'status' => $ticket->status->value,
            'used_at' => $ticket->used_at !== null ? (string) $ticket->used_at->utc()->toIso8601String() : null,
            'validation_window_before_minutes' => $windowMinutes,
            'validation_window_starts_at' => $showtime !== null
                ? (string) $showtime->starts_at->utc()->subMinutes($windowMinutes)->toIso8601String()
                : '',
            'validation_window_ends_at' => $showtime !== null
                ? (string) $showtime->ends_at->utc()->toIso8601String()
                : '',
            'booking' => [
                'ulid' => $booking !== null ? $booking->ulid : '',
                'code' => $booking !== null ? $booking->code : '',
                'paid_at' => $booking?->paid_at !== null ? (string) $booking->paid_at->utc()->toIso8601String() : null,
            ],
            'showtime' => [
                'ulid' => $showtime !== null ? $showtime->ulid : '',
                'starts_at' => $showtime !== null ? (string) $showtime->starts_at->utc()->toIso8601String() : '',
                'ends_at' => $showtime !== null ? (string) $showtime->ends_at->utc()->toIso8601String() : '',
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
