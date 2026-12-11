<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PaymentAttempt>
 */
class PaymentAttemptFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterMaking(function (PaymentAttempt $attempt): void {
            $attributes = $attempt->getAttributes();
            $booking = Booking::query()->findOrFail($attempt->booking_id);

            if (($attributes['amount'] ?? null) === null) {
                $attempt->amount = $booking->total_amount;
            }

            if (($attributes['expires_at'] ?? null) === null) {
                $attemptMinutes = (int) config('richie_cinema.payment_attempt_minutes', 8);
                $candidateExpiry = now()->utc()->addMinutes($attemptMinutes);
                $attempt->expires_at = $candidateExpiry->lessThan($booking->expires_at)
                    ? $candidateExpiry
                    : $booking->expires_at;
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
            'booking_id' => Booking::factory(),
            'idempotency_key' => static fn (): string => strtolower((string) Str::ulid()),
            'method' => PaymentMethod::Qris->value,
            'status' => PaymentStatus::Initiated->value,
            'amount' => null,
            'is_active' => 1,
            'expires_at' => null,
            'completed_at' => null,
            'gateway_reference' => null,
            'failure_reason' => null,
        ];
    }

    public function initiated(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PaymentStatus::Initiated->value,
            'is_active' => 1,
            'completed_at' => null,
            'failure_reason' => null,
        ]);
    }

    public function succeeded(?CarbonImmutable $completedAt = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PaymentStatus::Succeeded->value,
            'is_active' => null,
            'completed_at' => ($completedAt ?? now()->utc())->utc(),
            'gateway_reference' => 'sim-'.strtolower((string) Str::ulid()),
            'failure_reason' => null,
        ]);
    }

    public function failed(string $reason = 'Pembayaran ditolak oleh penyedia'): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PaymentStatus::Failed->value,
            'is_active' => null,
            'completed_at' => now()->utc(),
            'gateway_reference' => 'sim-'.strtolower((string) Str::ulid()),
            'failure_reason' => Str::limit($reason, 120, ''),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PaymentStatus::Expired->value,
            'is_active' => null,
            'expires_at' => now()->utc()->subMinute(),
            'completed_at' => now()->utc(),
            'failure_reason' => 'Waktu pembayaran habis',
        ]);
    }
}
