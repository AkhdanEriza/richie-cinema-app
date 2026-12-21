<?php

declare(strict_types=1);

use App\Actions\Ticket\IssueTickets;
use App\Contracts\TicketTokenSigner;
use App\Enums\TicketStatus;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\PaymentAttempt;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['richie_cinema.ticket.token_key' => str_repeat('c3', 32)]);
});

/**
 * @param  list<string>  $seatLabels
 * @return array{0: Booking, 1: Showtime}
 */
function makePaidBookingForTickets(array $seatLabels = ['A3', 'A1', 'A2']): array
{
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create([
        'grid_rows' => 2,
        'grid_cols' => 4,
    ]);

    foreach (range(1, 4) as $number) {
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

    $film = Film::factory()->nowShowing()->create();
    $startsAt = CarbonImmutable::now('UTC')->addHours(4);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
        'price_per_seat' => 50000,
    ]);
    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()
        ->for($customer)
        ->for($showtime)
        ->paid($startsAt->subHours(3))
        ->withSeats($seatLabels)
        ->create(['cinema_id' => $cinema->id]);

    PaymentAttempt::factory()->for($booking)->succeeded($startsAt->subHours(3))->create();

    return [$booking, $showtime];
}

it('issues one unique valid ticket per active booking seat ordered by seat label', function (): void {
    [$booking] = makePaidBookingForTickets(['A3', 'A1', 'A2']);

    $tickets = app(IssueTickets::class)->handle($booking);

    $issuedSeats = $tickets->map(static function (Ticket $ticket): string {
        $bookingSeat = BookingSeat::query()->with('seat')->findOrFail($ticket->booking_seat_id);

        return $bookingSeat->seat->row_label.$bookingSeat->seat->number;
    })->all();

    expect($tickets)->toHaveCount(3)
        ->and($issuedSeats)->toBe(['A1', 'A2', 'A3'])
        ->and($tickets->pluck('ulid')->unique())->toHaveCount(3)
        ->and($tickets->pluck('code')->unique())->toHaveCount(3)
        ->and($tickets->pluck('token_hash')->unique())->toHaveCount(3)
        ->and($tickets->every(static fn (Ticket $t): bool => $t->status === TicketStatus::Valid && $t->used_at === null))->toBeTrue();
})->group('T-TK-01');

it('generates 10-character ticket codes from the allowed unambiguous alphabet', function (): void {
    [$booking] = makePaidBookingForTickets(['A1', 'A2', 'A3', 'A4']);

    $tickets = app(IssueTickets::class)->handle($booking);

    foreach ($tickets as $ticket) {
        expect($ticket->code)
            ->toHaveLength(10)
            ->toMatch('/^[2-9A-HJKMNP-Z]{10}$/')
            ->not->toMatch('/[0O1IL]/');
    }
})->group('T-TK-02');

it('stores only the SHA-256 hash of the derived HMAC token and hides it on serialization', function (): void {
    [$booking] = makePaidBookingForTickets(['A1']);

    $ticket = app(IssueTickets::class)->handle($booking)->firstOrFail();
    $signer = app(TicketTokenSigner::class);
    $derivedToken = $signer->sign($ticket->ulid);
    $rawRow = DB::table('tickets')->where('id', $ticket->id)->first();

    expect($ticket->token_hash)->toBe(hash('sha256', $derivedToken))
        ->and($rawRow)->not->toBeNull()
        ->and(implode('|', array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', (array) $rawRow)))->not->toContain($derivedToken)
        ->and($ticket->toArray())->not->toHaveKey('token_hash');
})->group('T-TK-03');

it('retries code generation on unique collision and fails after exhausting 5 retries', function (): void {
    [$existingBooking] = makePaidBookingForTickets(['A1']);
    $existingTicket = app(IssueTickets::class)->handle($existingBooking)->firstOrFail();

    [$secondBooking] = makePaidBookingForTickets(['A2']);
    $sequence = [$existingTicket->code, $existingTicket->code, 'FRESH23456'];
    $index = 0;

    $ticket = app(IssueTickets::class)->handle(
        $secondBooking,
        static function () use (&$sequence, &$index): string {
            return $sequence[$index++] ?? 'FALLBK2345';
        },
    )->firstOrFail();

    expect($ticket->code)->toBe('FRESH23456')
        ->and($index)->toBe(3);

    [$thirdBooking] = makePaidBookingForTickets(['A3']);

    expect(static fn () => app(IssueTickets::class)->handle(
        $thirdBooking,
        static fn (): string => $existingTicket->code,
    ))->toThrow(RuntimeException::class, 'Unable to generate a unique ticket code after maximum retries.');

    expect(Ticket::query()->where('booking_seat_id', $thirdBooking->bookingSeats()->value('id'))->count())->toBe(0);
})->group('T-TK-04');
