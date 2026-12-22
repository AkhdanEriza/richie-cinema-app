<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Http\Resources\BookingResource;
use App\Http\Resources\PaymentAttemptResource;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class GetCustomerBooking
{
    public function __construct(
        private readonly ExpireBookings $expireBookings,
    ) {}

    /**
     * @return array{
     *     booking: array<string, mixed>,
     *     seat_hold_minutes: int,
     *     ticket_validation_window_before_minutes: int,
     *     active_payment: array<string, mixed>|null,
     *     payment_methods: list<string>,
     *     tickets: list<array{ulid: string, code: string, seat_label: string, status: string, used_at: string|null}>,
     * }
     */
    public function handle(Booking $booking): array
    {
        $nowUtc = CarbonImmutable::now('UTC');

        if ($booking->status === BookingStatus::PendingPayment && $booking->expires_at->lte($nowUtc)) {
            $this->expireBookings->expireBooking($booking->id, $nowUtc);
            $booking->refresh();
        }

        $booking->load([
            'showtime' => static fn (BelongsTo $query) => $query
                ->withTrashed()
                ->select([
                    'id',
                    'ulid',
                    'cinema_id',
                    'studio_id',
                    'film_id',
                    'starts_at',
                    'ends_at',
                    'price_per_seat',
                    'deleted_at',
                ]),
            'showtime.film' => static fn (BelongsTo $query) => $query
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
            'showtime.cinema' => static fn (BelongsTo $query) => $query->select([
                'id',
                'slug',
                'name',
                'city',
                'is_enabled',
            ]),
            'showtime.studio' => static fn (BelongsTo $query) => $query->select([
                'id',
                'name',
                'type',
            ]),
            'bookingSeats' => static fn (HasMany $query) => $query->select([
                'id',
                'booking_id',
                'seat_id',
            ]),
            'bookingSeats.seat' => static fn (BelongsTo $query) => $query->select([
                'id',
                'row_label',
                'number',
            ]),
            'activePaymentAttempt' => static fn (HasOne $query) => $query->select([
                'id',
                'ulid',
                'booking_id',
                'method',
                'status',
                'amount',
                'is_active',
                'expires_at',
                'completed_at',
                'gateway_reference',
                'failure_reason',
            ]),
        ]);

        if ($booking->status === BookingStatus::Paid) {
            $booking->bookingSeats->load([
                'ticket' => static fn (HasOne $query) => $query->select([
                    'id',
                    'ulid',
                    'code',
                    'booking_seat_id',
                    'status',
                    'used_at',
                ]),
            ]);
        }

        $activeAttempt = $booking->activePaymentAttempt;

        if (
            $booking->status === BookingStatus::PendingPayment
            && $activeAttempt !== null
            && $activeAttempt->expires_at->lte($nowUtc)
        ) {
            $this->expireBookings->expireAttempt($activeAttempt->id, $nowUtc);
            $activeAttempt = null;
        }

        /** @var list<array{ulid: string, code: string, seat_label: string, status: string, used_at: string|null}> $tickets */
        $tickets = [];

        if ($booking->status === BookingStatus::Paid) {
            $rawTickets = $booking->bookingSeats
                ->map(static function (BookingSeat $bookingSeat): ?array {
                    $ticket = $bookingSeat->ticket;

                    if (! $ticket instanceof Ticket) {
                        return null;
                    }

                    return [
                        'ulid' => $ticket->ulid,
                        'code' => $ticket->code,
                        'seat_label' => $bookingSeat->seat->row_label.$bookingSeat->seat->number,
                        'status' => $ticket->status->value,
                        'used_at' => $ticket->used_at !== null ? (string) $ticket->used_at->utc()->toIso8601String() : null,
                    ];
                })
                ->filter()
                ->sort(static fn (array $a, array $b): int => strnatcasecmp($a['seat_label'], $b['seat_label']))
                ->values()
                ->all();

            /** @var list<array{ulid: string, code: string, seat_label: string, status: string, used_at: string|null}> $tickets */
            $tickets = array_values($rawTickets);
        }

        return [
            'booking' => BookingResource::format($booking, $nowUtc),
            'seat_hold_minutes' => (int) config('richie_cinema.seat_hold_minutes', 10),
            'ticket_validation_window_before_minutes' => (int) config('richie_cinema.ticket_validation_window_before_minutes', 60),
            'active_payment' => $activeAttempt !== null ? PaymentAttemptResource::format($activeAttempt, $nowUtc) : null,
            'payment_methods' => array_map(
                static fn (PaymentMethod $method): string => $method->value,
                PaymentMethod::cases(),
            ),
            'tickets' => $tickets,
        ];
    }
}
