<?php

declare(strict_types=1);

use App\Actions\Ticket\IssueTickets;
use App\Actions\Ticket\ValidateTicket;
use App\Contracts\TicketTokenSigner;
use App\Enums\BookingStatus;
use App\Enums\OperationalEvent;
use App\Enums\TicketStatus;
use App\Enums\TicketValidationOutcome;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\PaymentAttempt;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\TicketValidation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    config([
        'richie_cinema.ticket.token_key' => str_repeat('a1', 32),
        'richie_cinema.ticket_validation_window_before_minutes' => 60,
    ]);
});

/**
 * @param  list<string>  $seatLabels
 * @return array{cinema: Cinema, studio: Studio, showtime: Showtime, booking: Booking, ticket: Ticket, validator: User}
 */
function makeValidationFixture(
    ?CarbonImmutable $startsAt = null,
    BookingStatus $bookingStatus = BookingStatus::Paid,
    array $seatLabels = ['A1'],
    ?Cinema $existingCinema = null,
): array {
    $cinema = $existingCinema ?? Cinema::factory()->create([
        'name' => 'AEON Mall Deltamas XXI',
        'city' => 'Cikarang',
    ]);
    $studio = Studio::factory()->for($cinema)->create([
        'name' => 'Studio 1',
        'grid_rows' => 1,
        'grid_cols' => max(2, count($seatLabels)),
    ]);

    foreach (range(1, max(2, count($seatLabels))) as $number) {
        $seat = new Seat([
            'studio_id' => $studio->id,
            'row_label' => 'A',
            'number' => $number,
            'grid_row' => 1,
            'grid_col' => $number,
        ]);
        $seat->is_enabled = true;
        $seat->save();
    }

    $film = Film::factory()->nowShowing()->create([
        'title' => 'Layar Malam Cikarang',
    ]);
    $resolvedStartsAt = $startsAt ?? CarbonImmutable::parse('2026-12-22 12:00:00', 'UTC');
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $resolvedStartsAt,
        'ends_at' => $resolvedStartsAt->addMinutes(120),
        'price_per_seat' => 45000,
    ]);

    $customer = User::factory()->customer()->create([
        'name' => 'Budi Pemilik Rahasia',
        'email' => 'budi.rahasia@example.com',
    ]);

    $factory = Booking::factory()->for($customer)->for($showtime)->withSeats($seatLabels);
    $factory = match ($bookingStatus) {
        BookingStatus::Paid => $factory->paid($resolvedStartsAt->subHours(2)),
        BookingStatus::PendingPayment => $factory->pendingPayment(),
        BookingStatus::Cancelled => $factory->cancelled($resolvedStartsAt->subHours(2)),
        BookingStatus::Expired => $factory->expired($resolvedStartsAt->subHours(2)),
    };

    $booking = $factory->create(['cinema_id' => $cinema->id]);

    if ($bookingStatus === BookingStatus::Paid) {
        PaymentAttempt::factory()->for($booking)->succeeded($resolvedStartsAt->subHours(2))->create();
        $tickets = app(IssueTickets::class)->handle($booking);
        /** @var Ticket $ticket */
        $ticket = $tickets->firstOrFail();
    } else {
        /** @var BookingSeat $bookingSeat */
        $bookingSeat = $booking->bookingSeats()->firstOrFail();
        $ticket = Ticket::factory()->for($bookingSeat)->valid()->create();
    }

    $validator = User::factory()->validator($cinema)->create();

    return [
        'cinema' => $cinema,
        'studio' => $studio,
        'showtime' => $showtime,
        'booking' => $booking,
        'ticket' => $ticket,
        'validator' => $validator,
    ];
}

it('accepts a valid ticket inside the window via QR token and manual code and records validation row', function (): void {
    $startsAt = CarbonImmutable::parse('2026-12-22 12:00:00', 'UTC');
    $now = $startsAt->subMinutes(30);
    $this->travelTo($now);

    $fixture = makeValidationFixture(startsAt: $startsAt, seatLabels: ['A1', 'A2']);
    $qrTicket = $fixture['ticket'];
    /** @var Ticket $manualTicket */
    $manualTicket = Ticket::query()->where('id', '!=', $qrTicket->id)->firstOrFail();
    $qrPayload = 'RC1.'.app(TicketTokenSigner::class)->sign($qrTicket->ulid);

    $qrResult = app(ValidateTicket::class)->handle($fixture['validator'], $qrPayload, 'req-qr-001');

    expect($qrResult->outcome)->toBe(TicketValidationOutcome::Accepted)
        ->and($qrResult->mode)->toBe('token')
        ->and($qrResult->message())->toBe('Tiket valid. Silakan masuk.')
        ->and($qrResult->filmTitle)->toBe('Layar Malam Cikarang')
        ->and($qrResult->studioName)->toBe('Studio 1')
        ->and($qrResult->seatLabel)->toBe('A1')
        ->and($qrResult->usedAt?->toIso8601String())->toBe($now->toIso8601String());

    $qrTicket->refresh();
    expect($qrTicket->status)->toBe(TicketStatus::Used)
        ->and($qrTicket->used_at?->toIso8601String())->toBe($now->toIso8601String());

    $qrLog = TicketValidation::query()->where('ticket_id', $qrTicket->id)->firstOrFail();
    expect($qrLog->outcome)->toBe(TicketValidationOutcome::Accepted)
        ->and($qrLog->validator_user_id)->toBe($fixture['validator']->id)
        ->and($qrLog->cinema_id)->toBe($fixture['cinema']->id)
        ->and($qrLog->request_id)->toBe('req-qr-001')
        ->and($qrLog->attempted_at->toIso8601String())->toBe($now->toIso8601String());

    $manualResult = app(ValidateTicket::class)->handle($fixture['validator'], $manualTicket->code, 'req-code-002');
    expect($manualResult->outcome)->toBe(TicketValidationOutcome::Accepted)
        ->and($manualResult->mode)->toBe('code')
        ->and($manualResult->seatLabel)->toBe('A2');

    expect(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-TK-08', 'T-TK-24');

it('rejects a second validation attempt on an already used ticket', function (): void {
    $startsAt = CarbonImmutable::parse('2026-12-22 12:00:00', 'UTC');
    $firstScanAt = $startsAt->subMinutes(20);
    $secondScanAt = $startsAt->subMinutes(10);

    $fixture = makeValidationFixture(startsAt: $startsAt);
    $qrPayload = 'RC1.'.app(TicketTokenSigner::class)->sign($fixture['ticket']->ulid);

    $this->travelTo($firstScanAt);
    $first = app(ValidateTicket::class)->handle($fixture['validator'], $qrPayload, 'req-first');
    expect($first->outcome)->toBe(TicketValidationOutcome::Accepted);

    $this->travelTo($secondScanAt);
    $second = app(ValidateTicket::class)->handle($fixture['validator'], $qrPayload, 'req-second');
    expect($second->outcome)->toBe(TicketValidationOutcome::RejectedAlreadyUsed)
        ->and($second->message())->toBe('Tiket sudah dipakai.')
        ->and($second->usedAt?->toIso8601String())->toBe($firstScanAt->toIso8601String());

    expect(TicketValidation::query()->where('ticket_id', $fixture['ticket']->id)->count())->toBe(2)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-TK-09', 'T-TK-24');

it('rejects tickets belonging to another cinema as not found with null ticket_id and logs security warning without token', function (): void {
    $startsAt = CarbonImmutable::parse('2026-12-22 12:00:00', 'UTC');
    $this->travelTo($startsAt->subMinutes(15));

    $fixtureA = makeValidationFixture(startsAt: $startsAt);
    $cinemaB = Cinema::factory()->create(['name' => 'CGV Living Plaza Jababeka']);
    $validatorB = User::factory()->validator($cinemaB)->create();

    $token = app(TicketTokenSigner::class)->sign($fixtureA['ticket']->ulid);
    $qrPayload = 'RC1.'.$token;

    /** @var list<array{level: string, message: string, context: array<string, mixed>}> $capturedLogs */
    $capturedLogs = [];
    Log::listen(static function (MessageLogged $event) use (&$capturedLogs): void {
        $capturedLogs[] = [
            'level' => $event->level,
            'message' => $event->message,
            'context' => $event->context,
        ];
    });

    $result = app(ValidateTicket::class)->handle($validatorB, $qrPayload, 'req-cross-cinema');

    expect($result->outcome)->toBe(TicketValidationOutcome::RejectedNotFound)
        ->and($result->message())->toBe('Tiket tidak ditemukan di bioskop ini.')
        ->and($fixtureA['ticket']->refresh()->status)->toBe(TicketStatus::Valid);

    $row = TicketValidation::query()->where('validator_user_id', $validatorB->id)->firstOrFail();
    expect($row->ticket_id)->toBeNull()
        ->and($row->cinema_id)->toBe($cinemaB->id)
        ->and($row->outcome)->toBe(TicketValidationOutcome::RejectedNotFound);

    $securityLogs = array_values(array_filter(
        $capturedLogs,
        static fn (array $log): bool => $log['message'] === OperationalEvent::SecurityTicketWrongCinema->value,
    ));

    expect($securityLogs)->toHaveCount(1)
        ->and($securityLogs[0]['level'])->toBe('warning')
        ->and($securityLogs[0]['context']['validator_cinema_id'])->toBe($cinemaB->id)
        ->and($securityLogs[0]['context']['ticket_cinema_id'])->toBe($fixtureA['cinema']->id)
        ->and(json_encode($securityLogs, JSON_THROW_ON_ERROR))->not->toContain($token)
        ->and(json_encode($securityLogs, JSON_THROW_ON_ERROR))->not->toContain($fixtureA['ticket']->code)
        ->and(json_encode($row->toArray(), JSON_THROW_ON_ERROR))->not->toContain($token)
        ->and(json_encode($row->toArray(), JSON_THROW_ON_ERROR))->not->toContain($fixtureA['ticket']->code);
})->group('T-TK-11', 'T-TK-19');

it('rejects validation 61 minutes before showtime start', function (): void {
    $startsAt = CarbonImmutable::parse('2026-12-22 12:00:00', 'UTC');
    $this->travelTo($startsAt->subMinutes(61));

    $fixture = makeValidationFixture(startsAt: $startsAt);
    $result = app(ValidateTicket::class)->handle($fixture['validator'], $fixture['ticket']->code);

    expect($result->outcome)->toBe(TicketValidationOutcome::RejectedOutsideWindow)
        ->and($result->message())->toBe('Belum waktunya atau jadwal sudah berakhir.')
        ->and($result->showtimeStartsAt?->toIso8601String())->toBe($startsAt->toIso8601String())
        ->and($fixture['ticket']->refresh()->status)->toBe(TicketStatus::Valid);
})->group('T-TK-12');

it('accepts validation exactly 60 minutes before showtime start', function (): void {
    $startsAt = CarbonImmutable::parse('2026-12-22 12:00:00', 'UTC');
    $this->travelTo($startsAt->subMinutes(60));

    $fixture = makeValidationFixture(startsAt: $startsAt);
    $result = app(ValidateTicket::class)->handle($fixture['validator'], $fixture['ticket']->code);

    expect($result->outcome)->toBe(TicketValidationOutcome::Accepted)
        ->and($fixture['ticket']->refresh()->status)->toBe(TicketStatus::Used);
})->group('T-TK-13');

it('accepts validation exactly at ends_at and rejects immediately after ends_at', function (): void {
    $startsAt = CarbonImmutable::parse('2026-12-22 12:00:00', 'UTC');
    $endsAt = $startsAt->addMinutes(120);

    $fixture = makeValidationFixture(startsAt: $startsAt, seatLabels: ['A1', 'A2']);
    $firstTicket = $fixture['ticket'];
    /** @var Ticket $secondTicket */
    $secondTicket = Ticket::query()->where('id', '!=', $firstTicket->id)->firstOrFail();

    $this->travelTo($endsAt);
    $atEnd = app(ValidateTicket::class)->handle($fixture['validator'], $firstTicket->code);
    expect($atEnd->outcome)->toBe(TicketValidationOutcome::Accepted);

    $this->travelTo($endsAt->addSecond());
    $afterEnd = app(ValidateTicket::class)->handle($fixture['validator'], $secondTicket->code);
    expect($afterEnd->outcome)->toBe(TicketValidationOutcome::RejectedOutsideWindow)
        ->and($secondTicket->refresh()->status)->toBe(TicketStatus::Valid);
})->group('T-TK-14');

it('rejects tickets whose booking is not paid', function (BookingStatus $status): void {
    $startsAt = CarbonImmutable::parse('2026-12-22 12:00:00', 'UTC');
    $this->travelTo($startsAt->subMinutes(15));

    $fixture = makeValidationFixture(startsAt: $startsAt, bookingStatus: $status);
    $result = app(ValidateTicket::class)->handle($fixture['validator'], $fixture['ticket']->code);

    expect($result->outcome)->toBe(TicketValidationOutcome::RejectedNotValid)
        ->and($result->message())->toBe('Tiket tidak berlaku.')
        ->and($fixture['ticket']->refresh()->status)->toBe(TicketStatus::Valid);
})->with([
    'pending_payment' => [BookingStatus::PendingPayment],
    'cancelled' => [BookingStatus::Cancelled],
    'expired' => [BookingStatus::Expired],
])->group('T-TK-15');

it('normalizes lowercase manual codes with spaces and hyphens', function (): void {
    $startsAt = CarbonImmutable::parse('2026-12-22 12:00:00', 'UTC');
    $this->travelTo($startsAt->subMinutes(15));

    $fixture = makeValidationFixture(startsAt: $startsAt);
    $rawCode = $fixture['ticket']->code;
    $formatted = strtolower(substr($rawCode, 0, 5).'-'.substr($rawCode, 5));
    $formatted = '  '.substr($formatted, 0, 3).' '.substr($formatted, 3).'  ';

    $result = app(ValidateTicket::class)->handle($fixture['validator'], $formatted);

    expect($result->outcome)->toBe(TicketValidationOutcome::Accepted)
        ->and($result->mode)->toBe('code')
        ->and($fixture['ticket']->refresh()->status)->toBe(TicketStatus::Used);
})->group('T-TK-16');

it('records rejected_invalid_token for malformed RC1 tokens without exposing the raw value', function (): void {
    $fixture = makeValidationFixture();
    $malformed = 'RC1.SHORTTOKEN';

    $result = app(ValidateTicket::class)->handle($fixture['validator'], $malformed);

    expect($result->outcome)->toBe(TicketValidationOutcome::RejectedInvalidToken)
        ->and($result->message())->toBe('Kode tidak dikenali.');

    $row = TicketValidation::query()->where('validator_user_id', $fixture['validator']->id)->firstOrFail();
    expect($row->ticket_id)->toBeNull()
        ->and($row->outcome)->toBe(TicketValidationOutcome::RejectedInvalidToken)
        ->and(json_encode($row->toArray(), JSON_THROW_ON_ERROR))->not->toContain($malformed);
})->group('T-TK-17', 'T-TK-19');

it('rotates token_hash for valid tickets only and preserves used tickets when rotating TICKET_TOKEN_KEY', function (): void {
    $startsAt = CarbonImmutable::parse('2026-12-22 12:00:00', 'UTC');
    $this->travelTo($startsAt->subMinutes(15));

    $oldKey = str_repeat('11', 32);
    $newKey = str_repeat('22', 32);
    config(['richie_cinema.ticket.token_key' => $oldKey]);

    $fixture = makeValidationFixture(startsAt: $startsAt, seatLabels: ['A1', 'A2']);
    $usedTicket = $fixture['ticket'];
    /** @var Ticket $validTicket */
    $validTicket = Ticket::query()->where('id', '!=', $usedTicket->id)->firstOrFail();

    $oldValidToken = 'RC1.'.app(TicketTokenSigner::class)->sign($validTicket->ulid);
    $oldUsedHash = $usedTicket->token_hash;

    // Redeem the first ticket before rotation.
    app(ValidateTicket::class)->handle($fixture['validator'], $usedTicket->code);
    expect($usedTicket->refresh()->status)->toBe(TicketStatus::Used);

    // Rotate key and run command.
    config(['richie_cinema.ticket.token_key' => $newKey]);

    $exitCode = Artisan::call('richie:rotate-ticket-key', ['--chunk' => 1]);
    expect($exitCode)->toBe(0);

    $usedTicket->refresh();
    $validTicket->refresh();

    expect($usedTicket->token_hash)->toBe($oldUsedHash);

    $oldScanResult = app(ValidateTicket::class)->handle($fixture['validator'], $oldValidToken);
    expect($oldScanResult->outcome)->toBe(TicketValidationOutcome::RejectedNotFound);

    $newValidToken = 'RC1.'.app(TicketTokenSigner::class)->sign($validTicket->ulid);
    $newScanResult = app(ValidateTicket::class)->handle($fixture['validator'], $newValidToken);
    expect($newScanResult->outcome)->toBe(TicketValidationOutcome::Accepted)
        ->and($validTicket->refresh()->status)->toBe(TicketStatus::Used);

    expect(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-TK-21', 'T-CF-12', 'T-TK-24');
