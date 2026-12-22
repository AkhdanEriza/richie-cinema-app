<?php

declare(strict_types=1);

use App\Actions\Ticket\IssueTickets;
use App\Contracts\QrRenderer;
use App\Contracts\TicketTokenSigner;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\PaymentAttempt;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\BookingPaidNotification;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    config([
        'richie_cinema.ticket.token_key' => str_repeat('d1', 32),
        'richie_cinema.ticket_validation_window_before_minutes' => 60,
    ]);
});

/**
 * @param  list<string>  $seatLabels
 * @return array{0: User, 1: Booking, 2: Collection<int, Ticket>, 3: Cinema}
 */
function makePaidTicketHttpFixture(array $seatLabels = ['A1', 'A2'], ?User $owner = null): array
{
    $cinema = Cinema::factory()->create([
        'name' => 'AEON Mall Deltamas XXI',
        'city' => 'Cikarang',
    ]);
    $studio = Studio::factory()->for($cinema)->create([
        'name' => 'Studio 1',
        'grid_rows' => 2,
        'grid_cols' => 4,
    ]);

    foreach (['A', 'B'] as $rowIndex => $rowLabel) {
        foreach (range(1, 4) as $number) {
            $seat = new Seat([
                'studio_id' => $studio->id,
                'row_label' => $rowLabel,
                'number' => $number,
                'grid_row' => $rowIndex + 1,
                'grid_col' => $number,
            ]);
            $seat->is_enabled = true;
            $seat->save();
        }
    }

    $film = Film::factory()->nowShowing()->create([
        'title' => 'Senja di Cikarang',
    ]);
    $startsAt = CarbonImmutable::parse('2026-12-22 12:00:00', 'UTC');
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
        'price_per_seat' => 45000,
    ]);

    $customer = $owner ?? User::factory()->customer()->create();
    $paidAt = CarbonImmutable::parse('2026-12-22 05:00:00', 'UTC');
    $booking = Booking::factory()
        ->for($customer)
        ->for($showtime)
        ->paid($paidAt)
        ->withSeats($seatLabels)
        ->create(['cinema_id' => $cinema->id]);

    PaymentAttempt::factory()->for($booking)->succeeded($paidAt)->create();

    $tickets = app(IssueTickets::class)->handle($booking);

    return [$customer, $booking, $tickets, $cinema];
}

it('renders e-ticket page and SVG QR for owner with no-store headers, RC1 token payload, and used status details', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-22 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$owner, $booking, $tickets] = makePaidTicketHttpFixture(['A1', 'A2']);
    /** @var Ticket $validTicket */
    $validTicket = $tickets->firstOrFail();
    /** @var Ticket $usedTicket */
    $usedTicket = $tickets->get(1);
    assert($usedTicket instanceof Ticket);

    $usedAt = CarbonImmutable::parse('2026-12-22 11:30:00', 'UTC');
    $usedTicket->forceFill([
        'status' => TicketStatus::Used->value,
        'used_at' => $usedAt,
    ])->save();

    $signer = app(TicketTokenSigner::class);
    $derivedToken = $signer->sign($validTicket->ulid);
    $expectedSvg = app(QrRenderer::class)->renderSvg('RC1.'.$derivedToken);

    $ticketUrl = route('tickets.show', ['ticket' => $validTicket->ulid]);
    $qrUrl = route('tickets.qr', ['ticket' => $validTicket->ulid]);

    expect($ticketUrl)->toContain($validTicket->ulid)->not->toContain($derivedToken)
        ->and($qrUrl)->toContain($validTicket->ulid)->not->toContain($derivedToken);

    $showResponse = $this->actingAs($owner)
        ->get($ticketUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/tickets/show')
            ->where('ticket.ulid', $validTicket->ulid)
            ->where('ticket.code', $validTicket->code)
            ->where('ticket.seat_label', 'A1')
            ->where('ticket.status', TicketStatus::Valid->value)
            ->where('ticket.used_at', null)
            ->where('ticket.validation_window_before_minutes', 60)
            ->where('ticket.booking.ulid', $booking->ulid)
            ->where('ticket.booking.code', $booking->code)
            ->where('ticket.showtime.film.title', 'Senja di Cikarang')
            ->where('ticket.showtime.cinema.name', 'AEON Mall Deltamas XXI')
            ->where('ticket.showtime.studio.name', 'Studio 1')
            ->missing('ticket.id')
            ->missing('ticket.token')
            ->missing('ticket.token_hash')
            ->missing('ticket.qr_svg')
        );

    expect((string) $showResponse->headers->get('Cache-Control'))->toContain('private')->toContain('no-store')
        ->and($showResponse->getContent())->not->toContain($derivedToken)
        ->and($showResponse->getContent())->not->toContain('RC1.');

    $qrResponse = $this->actingAs($owner)
        ->get($qrUrl)
        ->assertOk();

    expect((string) $qrResponse->headers->get('Cache-Control'))->toContain('private')->toContain('no-store')
        ->and((string) $qrResponse->headers->get('Content-Type'))->toContain('image/svg+xml')
        ->and((string) $qrResponse->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($qrResponse->getContent())->toBe($expectedSvg);

    // Owner can still open a used ticket and see its used status and timestamp.
    $usedResponse = $this->actingAs($owner)
        ->get(route('tickets.show', ['ticket' => $usedTicket->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/tickets/show')
            ->where('ticket.ulid', $usedTicket->ulid)
            ->where('ticket.status', TicketStatus::Used->value)
            ->where('ticket.used_at', $usedAt->toIso8601String())
        );

    expect((string) $usedResponse->headers->get('Cache-Control'))->toContain('private')->toContain('no-store');
})->group('T-TK-05');

it('returns 404 when another customer accesses tickets.show or tickets.qr and redirects guests', function (): void {
    [, , $tickets] = makePaidTicketHttpFixture(['A1']);
    /** @var Ticket $ticket */
    $ticket = $tickets->firstOrFail();

    $otherCustomer = User::factory()->customer()->create();

    $this->get(route('tickets.show', ['ticket' => $ticket->ulid]))
        ->assertRedirect(route('login'));

    $this->get(route('tickets.qr', ['ticket' => $ticket->ulid]))
        ->assertRedirect(route('login'));

    $this->actingAs($otherCustomer)
        ->get(route('tickets.show', ['ticket' => $ticket->ulid]))
        ->assertNotFound();

    $this->actingAs($otherCustomer)
        ->get(route('tickets.qr', ['ticket' => $ticket->ulid]))
        ->assertNotFound();
})->group('T-TK-06', 'T-AZ-24');

it('denies cinema admin, super admin, and validator from rendering any ticket QR', function (): void {
    [, , $tickets, $cinema] = makePaidTicketHttpFixture(['A1']);
    /** @var Ticket $customerTicket */
    $customerTicket = $tickets->firstOrFail();
    $customerTicket->load(['bookingSeat.booking']);

    $cinemaAdmin = User::factory()->cinemaAdmin($cinema)->withTwoFactor()->create();
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $validator = User::factory()->validator($cinema)->create();

    foreach ([$cinemaAdmin, $superAdmin, $validator] as $staff) {
        expect(Gate::forUser($staff)->allows('renderQr', $customerTicket))->toBeFalse();

        $qrResponse = $this->actingAs($staff)
            ->get(route('tickets.qr', ['ticket' => $customerTicket->ulid]));

        expect($qrResponse->getStatusCode())->toBeIn([403, 404])
            ->and((string) $qrResponse->getContent())->not->toContain('<svg');
    }

    // Even if a staff user somehow owns a booking row directly in DB, TicketPolicy::renderQr denies with 403.
    foreach ([$cinemaAdmin, $superAdmin] as $admin) {
        [, , $staffOwnedTickets] = makePaidTicketHttpFixture(['B1'], owner: $admin);
        /** @var Ticket $staffTicket */
        $staffTicket = $staffOwnedTickets->firstOrFail();

        $this->actingAs($admin)
            ->get(route('tickets.qr', ['ticket' => $staffTicket->ulid]))
            ->assertForbidden();
    }
})->group('T-TK-07');

it('scopes bookings.show and tickets.show to the owner with constant query counts', function (): void {
    [$ownerOne, $bookingOne, $ticketsOne] = makePaidTicketHttpFixture(['A1']);
    [$ownerSix, $bookingSix, $ticketsSix] = makePaidTicketHttpFixture(['A1', 'A2', 'A3', 'A4', 'B1', 'B2']);

    $this->actingAs($ownerOne)
        ->get(route('bookings.show', ['booking' => $bookingSix->ulid]))
        ->assertNotFound();

    $measure = function (User $user, string $url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($user)->get($url)->assertOk();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $bookingQueriesOne = $measure($ownerOne, route('bookings.show', ['booking' => $bookingOne->ulid]));
    $bookingQueriesSix = $measure($ownerSix, route('bookings.show', ['booking' => $bookingSix->ulid]));

    expect($bookingQueriesSix)->toBe($bookingQueriesOne)
        ->and($bookingQueriesSix)->toBeLessThanOrEqual(12);

    /** @var Ticket $ticketOne */
    $ticketOne = $ticketsOne->firstOrFail();
    /** @var Ticket $ticketSix */
    $ticketSix = $ticketsSix->firstOrFail();

    $ticketQueriesOne = $measure($ownerOne, route('tickets.show', ['ticket' => $ticketOne->ulid]));
    $ticketQueriesSix = $measure($ownerSix, route('tickets.show', ['ticket' => $ticketSix->ulid]));

    expect($ticketQueriesSix)->toBe($ticketQueriesOne)
        ->and($ticketQueriesSix)->toBeLessThanOrEqual(12);
})->group('T-TK-22');

it('renders e-ticket email in HTML and plain text with booking link, no QR or token, and dispatches after commit', function (): void {
    [$owner, $booking, $tickets] = makePaidTicketHttpFixture(['A1', 'A2']);
    /** @var Ticket $firstTicket */
    $firstTicket = $tickets->firstOrFail();
    $derivedToken = app(TicketTokenSigner::class)->sign($firstTicket->ulid);

    $notification = new BookingPaidNotification(
        bookingUlid: $booking->ulid,
        bookingCode: $booking->code,
        filmTitle: 'Senja di Cikarang',
        cinemaName: 'AEON Mall Deltamas XXI',
        studioName: 'Studio 1',
        startsAtIso: (string) $booking->showtime->starts_at->utc()->toIso8601String(),
        seatLabels: ['A1', 'A2'],
        totalAmount: 90000,
    );

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->afterCommit)->toBeTrue();

    $mailMessage = $notification->toMail($owner);
    $expectedUrl = route('bookings.show', ['booking' => $booking->ulid]);
    $markdown = app(Markdown::class);
    $html = (string) $markdown->render($mailMessage->markdown ?? 'notifications::email', $mailMessage->data());
    $plainText = (string) $markdown->renderText($mailMessage->markdown ?? 'notifications::email', $mailMessage->data());

    expect($mailMessage->subject)->toBe('Pembayaran berhasil: pesanan '.$booking->code)
        ->and($mailMessage->actionUrl)->toBe($expectedUrl);

    foreach ([$html, $plainText] as $rendered) {
        expect($rendered)
            ->toContain($booking->code)
            ->toContain('Senja di Cikarang')
            ->toContain('AEON Mall Deltamas XXI')
            ->toContain('Studio 1')
            ->toContain('A1, A2')
            ->toContain('Rp 90.000')
            ->toContain($expectedUrl)
            ->not->toContain('<svg')
            ->not->toContain('data:image')
            ->not->toContain('RC1.')
            ->not->toContain($derivedToken);
    }

    // Verify queued notification job preserves afterCommit so it is only pushed after commit.
    Queue::fake();

    $owner->notify($notification);

    Queue::assertPushed(SendQueuedNotifications::class, function (SendQueuedNotifications $job) use ($booking): bool {
        return $job->afterCommit === true
            && $job->notification instanceof BookingPaidNotification
            && $job->notification->bookingUlid === $booking->ulid;
    });
})->group('T-TK-23', 'T-UI-10');
