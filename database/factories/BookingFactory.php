<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Enums\StudioType;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Support\ShortCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterMaking(function (Booking $booking): void {
            $attributes = $booking->getAttributes();
            $showtime = Showtime::withTrashed()->findOrFail($booking->showtime_id);

            if (($attributes['cinema_id'] ?? null) === null) {
                $booking->cinema_id = $showtime->cinema_id;
            }

            if (($attributes['unit_price'] ?? null) === null) {
                $booking->unit_price = $showtime->price_per_seat;
            }

            if (($attributes['total_amount'] ?? null) === null) {
                $booking->total_amount = $booking->seat_count * $booking->unit_price;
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
            'code' => static fn (): string => ShortCode::bookingCode(),
            'user_id' => User::factory()->customer(),
            'cinema_id' => null,
            'showtime_id' => Showtime::factory(),
            'status' => BookingStatus::PendingPayment->value,
            'seat_count' => 1,
            'unit_price' => null,
            'total_amount' => null,
            'is_pending' => 1,
            'expires_at' => static fn (): CarbonImmutable => now()->utc()->addMinutes(
                (int) config('richie_cinema.seat_hold_minutes', 10),
            ),
            'paid_at' => null,
            'cancelled_at' => null,
            'expired_at' => null,
        ];
    }

    public function pendingPayment(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => BookingStatus::PendingPayment->value,
            'is_pending' => 1,
            'expires_at' => now()->utc()->addMinutes((int) config('richie_cinema.seat_hold_minutes', 10)),
            'paid_at' => null,
            'cancelled_at' => null,
            'expired_at' => null,
        ]);
    }

    public function paid(?CarbonImmutable $paidAt = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => BookingStatus::Paid->value,
            'is_pending' => null,
            'paid_at' => ($paidAt ?? now()->utc())->utc(),
            'cancelled_at' => null,
            'expired_at' => null,
        ]);
    }

    public function expired(?CarbonImmutable $expiredAt = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => BookingStatus::Expired->value,
            'is_pending' => null,
            'expires_at' => ($expiredAt ?? now()->utc())->utc()->subMinute(),
            'paid_at' => null,
            'cancelled_at' => null,
            'expired_at' => ($expiredAt ?? now()->utc())->utc(),
        ]);
    }

    public function cancelled(?CarbonImmutable $cancelledAt = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => BookingStatus::Cancelled->value,
            'is_pending' => null,
            'paid_at' => null,
            'cancelled_at' => ($cancelledAt ?? now()->utc())->utc(),
            'expired_at' => null,
        ]);
    }

    /**
     * @param  list<string>  $labels
     */
    public function withSeats(array $labels): static
    {
        if ($labels === []) {
            throw new InvalidArgumentException('Seat labels must not be empty.');
        }

        return $this->state(fn (array $attributes): array => [
            'seat_count' => count($labels),
            'total_amount' => null,
        ])->afterCreating(function (Booking $booking) use ($labels): void {
            $showtime = Showtime::withTrashed()->findOrFail($booking->showtime_id);
            $isActive = in_array($booking->status, [BookingStatus::PendingPayment, BookingStatus::Paid], true);
            $releasedAt = $isActive
                ? null
                : ($booking->cancelled_at ?? $booking->expired_at ?? now()->utc());
            $expiresAt = $booking->status === BookingStatus::PendingPayment
                ? $booking->expires_at
                : null;

            foreach ($labels as $label) {
                $seat = $this->resolveOrCreateSeat($showtime->studio_id, $label);

                $bookingSeat = new BookingSeat;
                $bookingSeat->forceFill([
                    'booking_id' => $booking->id,
                    'showtime_id' => $booking->showtime_id,
                    'studio_id' => $showtime->studio_id,
                    'seat_id' => $seat->id,
                    'is_active' => $isActive ? 1 : null,
                    'expires_at' => $expiresAt,
                    'released_at' => $releasedAt,
                ])->save();
            }
        });
    }

    private function resolveOrCreateSeat(int $studioId, string $label): Seat
    {
        if (preg_match('/^([A-Z]{1,3})(\d+)$/', strtoupper(trim($label)), $matches) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid seat label: %s', $label));
        }

        $rowLabel = $matches[1];
        $number = (int) $matches[2];

        $existing = Seat::query()
            ->where('studio_id', $studioId)
            ->where('row_label', $rowLabel)
            ->where('number', $number)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $studio = Studio::query()->findOrFail($studioId);
        $aisleAfter = match ($studio->type) {
            StudioType::Regular => 6,
            StudioType::LargeScreen => 7,
            StudioType::Premier => null,
        };

        $gridRow = strlen($rowLabel) === 1 ? (ord($rowLabel) - 64) : ((int) Seat::query()->where('studio_id', $studioId)->max('grid_row') + 1);
        $gridCol = ($aisleAfter !== null && $number > $aisleAfter) ? $number + 1 : $number;

        $collision = Seat::query()
            ->where('studio_id', $studioId)
            ->where('grid_row', $gridRow)
            ->where('grid_col', $gridCol)
            ->exists();

        if ($collision) {
            $gridRow = (int) Seat::query()->where('studio_id', $studioId)->max('grid_row') + 1;
        }

        return Seat::query()->create([
            'studio_id' => $studioId,
            'row_label' => $rowLabel,
            'number' => $number,
            'grid_row' => $gridRow,
            'grid_col' => $gridCol,
        ]);
    }
}
