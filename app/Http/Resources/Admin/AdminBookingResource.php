<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Enums\BookingStatus;
use App\Enums\TicketStatus;
use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Booking
 */
final class AdminBookingResource extends JsonResource
{
    private bool $includeCustomerDetails = false;

    private bool $includeDetails = false;

    public function __construct(Booking $resource)
    {
        parent::__construct($resource);
    }

    public function withCustomerDetails(bool $include): self
    {
        $this->includeCustomerDetails = $include;

        return $this;
    }

    public function withDetails(bool $include): self
    {
        $this->includeDetails = $include;

        return $this;
    }

    public static function maskName(string $name): string
    {
        $trimmed = trim($name);

        if ($trimmed === '') {
            return '***';
        }

        $parts = preg_split('/\s+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY);

        if (! is_array($parts)) {
            return '***';
        }

        $masked = array_map(
            static fn (string $word): string => mb_substr($word, 0, 1, 'UTF-8').'***',
            $parts,
        );

        return implode(' ', $masked);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Booking $booking */
        $booking = $this->resource;

        $customer = null;
        if ($booking->relationLoaded('user') && $booking->user !== null) {
            $customer = $this->includeCustomerDetails
                ? [
                    'ulid' => $booking->user->ulid,
                    'name' => $booking->user->name,
                    'email' => $booking->user->email,
                ]
                : [
                    'ulid' => null,
                    'name' => self::maskName($booking->user->name),
                    'email' => null,
                ];
        }

        $cinema = null;
        if ($booking->relationLoaded('cinema') && $booking->cinema !== null) {
            $cinema = [
                'slug' => $booking->cinema->slug,
                'name' => $booking->cinema->name,
                'city' => $booking->cinema->city,
            ];
        }

        $showtime = null;
        if ($booking->relationLoaded('showtime') && $booking->showtime !== null) {
            $showtimeModel = $booking->showtime;
            $film = null;
            if ($showtimeModel->relationLoaded('film') && $showtimeModel->film !== null) {
                $film = [
                    'slug' => $showtimeModel->film->slug,
                    'title' => $showtimeModel->film->title,
                    'age_rating' => $showtimeModel->film->age_rating->value,
                    'duration_minutes' => $showtimeModel->film->duration_minutes,
                    'is_deleted' => $showtimeModel->film->trashed(),
                ];
            }

            $studio = null;
            if ($showtimeModel->relationLoaded('studio') && $showtimeModel->studio !== null) {
                $studio = [
                    'ulid' => $showtimeModel->studio->ulid,
                    'name' => $showtimeModel->studio->name,
                    'type' => $showtimeModel->studio->type->value,
                ];
            }

            $showtime = [
                'ulid' => $showtimeModel->ulid,
                'starts_at' => $showtimeModel->starts_at->utc()->toIso8601String(),
                'ends_at' => $showtimeModel->ends_at->utc()->toIso8601String(),
                'is_deleted' => $showtimeModel->trashed(),
                'film' => $film,
                'studio' => $studio,
            ];
        }

        $seatLabels = [];
        $tickets = [];
        $validTickets = 0;
        $usedTickets = 0;

        if ($booking->relationLoaded('bookingSeats')) {
            foreach ($booking->bookingSeats as $bookingSeat) {
                $seatLabel = $bookingSeat->relationLoaded('seat') && $bookingSeat->seat !== null
                    ? $bookingSeat->seat->row_label.$bookingSeat->seat->number
                    : null;

                if ($seatLabel !== null) {
                    $seatLabels[] = $seatLabel;
                }

                if ($this->includeDetails && $bookingSeat->relationLoaded('ticket') && $bookingSeat->ticket !== null) {
                    $ticket = $bookingSeat->ticket;

                    if ($ticket->status === TicketStatus::Used) {
                        $usedTickets++;
                    } elseif ($ticket->status === TicketStatus::Valid) {
                        $validTickets++;
                    }

                    $tickets[] = [
                        'ulid' => $ticket->ulid,
                        'seat_label' => $seatLabel ?? '-',
                        'status' => $ticket->status->value,
                        'used_at' => $ticket->used_at?->utc()->toIso8601String(),
                    ];
                }
            }
        }

        sort($seatLabels, SORT_NATURAL);

        $data = [
            'ulid' => $booking->ulid,
            'code' => $booking->code,
            'status' => $booking->status->value,
            'seat_count' => $booking->seat_count,
            'unit_price' => $booking->unit_price,
            'total_amount' => $booking->total_amount,
            'created_at' => $booking->created_at?->utc()->toIso8601String(),
            'expires_at' => $booking->expires_at->utc()->toIso8601String(),
            'paid_at' => $booking->paid_at?->utc()->toIso8601String(),
            'cancelled_at' => $booking->cancelled_at?->utc()->toIso8601String(),
            'expired_at' => $booking->expired_at?->utc()->toIso8601String(),
            'seats' => $seatLabels,
            'customer' => $customer,
            'cinema' => $cinema,
            'showtime' => $showtime,
        ];

        if (! $this->includeDetails) {
            return $data;
        }

        usort(
            $tickets,
            static fn (array $left, array $right): int => strnatcmp($left['seat_label'], $right['seat_label']),
        );

        $paymentAttempts = [];
        if ($booking->relationLoaded('paymentAttempts')) {
            foreach ($booking->paymentAttempts as $attempt) {
                $paymentAttempts[] = [
                    'ulid' => $attempt->ulid,
                    'status' => $attempt->status->value,
                    'method' => $attempt->method->value,
                    'amount' => $attempt->amount,
                    'created_at' => $attempt->created_at?->utc()->toIso8601String(),
                    'completed_at' => $attempt->completed_at?->utc()->toIso8601String(),
                    'expires_at' => $attempt->expires_at->utc()->toIso8601String(),
                ];
            }
        }

        return [
            ...$data,
            'timeline' => $this->buildTimeline($booking),
            'payment_attempts' => $paymentAttempts,
            'tickets_summary' => [
                'total' => count($tickets),
                'valid' => $validTickets,
                'used' => $usedTickets,
            ],
            'tickets' => $tickets,
        ];
    }

    /**
     * @return list<array{key: string, label: string, occurred_at: string, tone: 'info'|'success'|'warning'|'neutral'}>
     */
    private function buildTimeline(Booking $booking): array
    {
        $events = [];

        if ($booking->created_at !== null) {
            $events[] = [
                'key' => 'created',
                'label' => 'Pesanan dibuat dan kursi dikunci',
                'occurred_at' => $booking->created_at->utc()->toIso8601String(),
                'tone' => 'info',
            ];
        }

        if ($booking->paid_at !== null) {
            $events[] = [
                'key' => 'paid',
                'label' => 'Pembayaran lunas',
                'occurred_at' => $booking->paid_at->utc()->toIso8601String(),
                'tone' => 'success',
            ];
        }

        if ($booking->cancelled_at !== null) {
            $events[] = [
                'key' => 'cancelled',
                'label' => 'Pesanan dibatalkan',
                'occurred_at' => $booking->cancelled_at->utc()->toIso8601String(),
                'tone' => 'neutral',
            ];
        }

        if ($booking->expired_at !== null) {
            $events[] = [
                'key' => 'expired',
                'label' => 'Pesanan kedaluwarsa',
                'occurred_at' => $booking->expired_at->utc()->toIso8601String(),
                'tone' => 'neutral',
            ];
        }

        if ($booking->status === BookingStatus::PendingPayment) {
            $events[] = [
                'key' => 'expires_at',
                'label' => 'Batas waktu pembayaran',
                'occurred_at' => $booking->expires_at->utc()->toIso8601String(),
                'tone' => 'warning',
            ];
        }

        return $events;
    }
}
