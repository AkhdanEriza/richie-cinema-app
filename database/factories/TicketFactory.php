<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TicketStatus;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Ticket;
use App\Support\ShortCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterMaking(function (Ticket $ticket): void {
            $attributes = $ticket->getAttributes();

            if (($attributes['booking_seat_id'] ?? null) === null) {
                $booking = Booking::factory()->paid()->withSeats(['A1'])->create();
                /** @var BookingSeat $bookingSeat */
                $bookingSeat = $booking->bookingSeats()->firstOrFail();
                $ticket->booking_seat_id = $bookingSeat->id;
            }

            if (($attributes['token_hash'] ?? null) === null) {
                $ticket->token_hash = ShortCode::ticketTokenHash($ticket->ulid);
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ulid' => static fn (): string => strtolower((string) Str::ulid()),
            'code' => static fn (): string => ShortCode::ticketCode(),
            'booking_seat_id' => null,
            'token_hash' => null,
            'status' => TicketStatus::Valid->value,
            'used_at' => null,
        ];
    }

    public function valid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TicketStatus::Valid->value,
            'used_at' => null,
        ]);
    }

    public function used(?CarbonImmutable $usedAt = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TicketStatus::Used->value,
            'used_at' => ($usedAt ?? now()->utc())->utc(),
        ]);
    }
}
