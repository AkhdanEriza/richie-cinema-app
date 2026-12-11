<?php

declare(strict_types=1);

use App\Authorization\CinemaScope;
use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentWebhookOutcome;
use App\Enums\TicketStatus;
use App\Enums\TicketValidationOutcome;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\PaymentAttempt;
use App\Models\PaymentWebhookEvent;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\TicketValidation;
use App\Models\User;
use App\Support\ShortCode;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Support\Str;

it('enforces mass assignment guards, casts, hidden attributes, and scopes on transaction models', function (): void {
    expect(fn (): Booking => Booking::query()->create([
        'status' => BookingStatus::Paid->value,
    ]))->toThrow(MassAssignmentException::class);

    expect(fn (): Ticket => Ticket::query()->create([
        'status' => TicketStatus::Valid->value,
    ]))->toThrow(MassAssignmentException::class);

    $cinema = Cinema::factory()->create();
    $otherCinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->withSeats()->create();
    $showtime = Showtime::factory()->for($studio)->create();

    $booking = Booking::factory()->for($showtime)->paid()->withSeats(['A1', 'A2'])->create();
    $attempt = PaymentAttempt::factory()->for($booking)->succeeded()->create();

    $webhook = PaymentWebhookEvent::query()->create([
        'event_id' => 'evt-'.strtolower((string) Str::ulid()),
        'payment_attempt_id' => $attempt->id,
        'event_type' => 'payment.succeeded',
        'outcome' => PaymentWebhookOutcome::Processed,
        'payload' => ['amount' => $booking->total_amount],
        'received_at' => now()->utc(),
        'processed_at' => now()->utc(),
    ])->refresh();

    /** @var BookingSeat $bookingSeat */
    $bookingSeat = $booking->bookingSeats()->firstOrFail();
    $ticket = Ticket::factory()->for($bookingSeat)->used()->create();
    $validator = User::factory()->validator($cinema)->create();

    $validation = TicketValidation::query()->create([
        'ticket_id' => $ticket->id,
        'validator_user_id' => $validator->id,
        'cinema_id' => $cinema->id,
        'outcome' => TicketValidationOutcome::Accepted,
        'attempted_at' => now()->utc(),
        'request_id' => 'req-tx-1',
    ])->refresh();

    expect($booking->status)->toBe(BookingStatus::Paid)
        ->and($booking->cinema_id)->toBe($cinema->id)
        ->and($booking->seat_count)->toBe(2)
        ->and($booking->total_amount)->toBe($booking->unit_price * 2)
        ->and($booking->getRouteKeyName())->toBe('ulid')
        ->and($attempt->method)->toBe(PaymentMethod::Qris)
        ->and($attempt->status)->toBe(PaymentStatus::Succeeded)
        ->and($webhook->outcome)->toBe(PaymentWebhookOutcome::Processed)
        ->and($webhook->payload)->toBe(['amount' => $booking->total_amount])
        ->and($ticket->status)->toBe(TicketStatus::Used)
        ->and($ticket->toArray())->not->toHaveKey('token_hash')
        ->and($ticket->token_hash)->toBe(ShortCode::ticketTokenHash($ticket->ulid))
        ->and($validation->outcome)->toBe(TicketValidationOutcome::Accepted)
        ->and(Booking::query()->forScope(CinemaScope::cinema($cinema->id))->count())->toBe(1)
        ->and(Booking::query()->forScope(CinemaScope::cinema($otherCinema->id))->count())->toBe(0)
        ->and(TicketValidation::query()->forScope(CinemaScope::cinema($cinema->id))->count())->toBe(1)
        ->and(TicketValidation::query()->forScope(CinemaScope::cinema($otherCinema->id))->count())->toBe(0);
});

it('creates valid database states across all booking, payment attempt, and ticket factory states', function (): void {
    $pending = Booking::factory()->pendingPayment()->withSeats(['A1', 'A7'])->create();
    $paid = Booking::factory()->paid()->withSeats(['B1'])->create();
    $expired = Booking::factory()->expired()->withSeats(['C1'])->create();
    $cancelled = Booking::factory()->cancelled()->withSeats(['D1'])->create();

    $pendingSeats = $pending->bookingSeats()->with('seat')->get();

    expect($pending->is_pending)->toBe(1)
        ->and($pendingSeats->where('is_active', 1)->count())->toBe(2)
        ->and($pendingSeats->firstWhere('seat.number', 7)?->seat?->grid_col)->toBe(8)
        ->and($paid->is_pending)->toBeNull()
        ->and($paid->paid_at)->not->toBeNull()
        ->and($paid->bookingSeats()->where('is_active', 1)->count())->toBe(1)
        ->and($expired->expired_at)->not->toBeNull()
        ->and($expired->bookingSeats()->whereNull('is_active')->whereNotNull('released_at')->count())->toBe(1)
        ->and($cancelled->cancelled_at)->not->toBeNull()
        ->and($cancelled->bookingSeats()->whereNull('is_active')->whereNotNull('released_at')->count())->toBe(1);

    $initiated = PaymentAttempt::factory()->for($pending)->initiated()->create();
    $failed = PaymentAttempt::factory()->for($expired)->failed()->create();
    $expiredAttempt = PaymentAttempt::factory()->for($cancelled)->expired()->create();
    $succeeded = PaymentAttempt::factory()->for($paid)->succeeded()->create();

    expect($initiated->is_active)->toBe(1)
        ->and($failed->status)->toBe(PaymentStatus::Failed)
        ->and($failed->is_active)->toBeNull()
        ->and($expiredAttempt->status)->toBe(PaymentStatus::Expired)
        ->and($expiredAttempt->expires_at->isPast())->toBeTrue()
        ->and($succeeded->status)->toBe(PaymentStatus::Succeeded)
        ->and($succeeded->amount)->toBe($paid->total_amount);

    $validTicket = Ticket::factory()->valid()->create();
    expect($validTicket->status)->toBe(TicketStatus::Valid)
        ->and($validTicket->used_at)->toBeNull()
        ->and($validTicket->bookingSeat)->toBeInstanceOf(BookingSeat::class);
});
