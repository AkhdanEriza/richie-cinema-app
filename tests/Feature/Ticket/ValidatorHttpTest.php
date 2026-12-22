<?php

declare(strict_types=1);

use App\Actions\Ticket\IssueTickets;
use App\Contracts\TicketTokenSigner;
use App\Enums\TicketStatus;
use App\Enums\TicketValidationOutcome;
use App\Models\Booking;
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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Cache::flush();
    config([
        'richie_cinema.ticket.token_key' => str_repeat('e4', 32),
        'richie_cinema.ticket_validation_window_before_minutes' => 60,
        'richie_cinema.ticket_manual_fail_limit_per_minute' => 10,
    ]);
});

/**
 * @param  list<string>  $seatLabels
 * @return array{cinema: Cinema, showtime: Showtime, customer: User, ticket: Ticket, tickets: list<Ticket>, validator: User}
 */
function makeValidatorHttpFixture(
    ?CarbonImmutable $startsAt = null,
    array $seatLabels = ['A1', 'A2'],
    ?Cinema $cinemaOverride = null,
): array {
    $cinema = $cinemaOverride ?? Cinema::factory()->create([
        'name' => 'AEON Mall Deltamas XXI',
        'city' => 'Cikarang',
    ]);
    $studio = Studio::factory()->for($cinema)->create([
        'name' => 'Studio 2',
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
        'title' => 'Fajar di Jababeka',
    ]);
    $resolvedStartsAt = $startsAt ?? CarbonImmutable::parse('2026-12-22 12:00:00', 'UTC');
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $resolvedStartsAt,
        'ends_at' => $resolvedStartsAt->addMinutes(110),
        'price_per_seat' => 45000,
    ]);
    $customer = User::factory()->customer()->create([
        'name' => 'Rahasia Nama Pelanggan',
        'email' => 'rahasia.pelanggan@example.com',
    ]);
    $booking = Booking::factory()->for($customer)->for($showtime)->paid($resolvedStartsAt->subHours(2))->withSeats($seatLabels)->create([
        'cinema_id' => $cinema->id,
    ]);
    PaymentAttempt::factory()->for($booking)->succeeded($resolvedStartsAt->subHours(2))->create();

    /** @var list<Ticket> $tickets */
    $tickets = app(IssueTickets::class)->handle($booking)->all();
    $validator = User::factory()->validator($cinema)->create();

    return [
        'cinema' => $cinema,
        'showtime' => $showtime,
        'customer' => $customer,
        'ticket' => $tickets[0],
        'tickets' => $tickets,
        'validator' => $validator,
    ];
}

it('validates tickets over HTTP, redirects 303 to dashboard with no-store header, and hides owner PII', function (): void {
    $startsAt = CarbonImmutable::parse('2026-12-22 12:00:00', 'UTC');
    $now = $startsAt->subMinutes(20);
    $this->travelTo($now);

    $fixture = makeValidatorHttpFixture(startsAt: $startsAt, seatLabels: ['A1', 'A2']);
    $qrTicket = $fixture['tickets'][0];
    $manualTicket = $fixture['tickets'][1];
    $rawToken = app(TicketTokenSigner::class)->sign($qrTicket->ulid);
    $qrPayload = 'RC1.'.$rawToken;

    /** @var list<array{level: string, message: string, context: array<string, mixed>}> $capturedLogs */
    $capturedLogs = [];
    Log::listen(static function (MessageLogged $event) use (&$capturedLogs): void {
        $capturedLogs[] = [
            'level' => $event->level,
            'message' => $event->message,
            'context' => $event->context,
        ];
    });

    $postQr = $this->actingAs($fixture['validator'])
        ->post(route('validator.validations.store'), ['value' => $qrPayload]);
    $postQr->assertStatus(303)->assertRedirect(route('validator.dashboard'));

    $dashboardResponse = $this->actingAs($fixture['validator'])
        ->get(route('validator.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('validator/dashboard')
            ->where('cinema.slug', $fixture['cinema']->slug)
            ->where('cinema.name', 'AEON Mall Deltamas XXI')
            ->where('last_result.outcome', TicketValidationOutcome::Accepted->value)
            ->where('last_result.message', 'Tiket valid. Silakan masuk.')
            ->where('last_result.details.film_title', 'Fajar di Jababeka')
            ->where('last_result.details.studio_name', 'Studio 2')
            ->where('last_result.details.seat_label', 'A1')
            ->has('recent', 1)
            ->where('recent.0.outcome', TicketValidationOutcome::Accepted->value)
            ->missing('recent.0.id')
            ->missing('recent.0.ticket_id')
            ->missing('recent.0.code')
            ->missing('recent.0.token')
        );

    expect((string) $dashboardResponse->headers->get('Cache-Control'))->toContain('private')->toContain('no-store')
        ->and((string) $dashboardResponse->getContent())->not->toContain('Rahasia Nama Pelanggan')
        ->and((string) $dashboardResponse->getContent())->not->toContain('rahasia.pelanggan@example.com')
        ->and((string) $dashboardResponse->getContent())->not->toContain($rawToken)
        ->and((string) $dashboardResponse->getContent())->not->toContain($qrTicket->code);

    // Second scan on same QR ticket -> rejected_already_used.
    $this->actingAs($fixture['validator'])
        ->post(route('validator.validations.store'), ['value' => $qrPayload])
        ->assertStatus(303);

    $this->actingAs($fixture['validator'])
        ->get(route('validator.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('last_result.outcome', TicketValidationOutcome::RejectedAlreadyUsed->value)
            ->where('last_result.message', 'Tiket sudah dipakai.')
            ->where('last_result.details.used_at', $now->toIso8601String())
        );

    // Manual code normalized with lowercase, spaces, and hyphen.
    $normalizedInput = '  '.strtolower(substr($manualTicket->code, 0, 5).' - '.substr($manualTicket->code, 5)).'  ';
    $this->actingAs($fixture['validator'])
        ->post(route('validator.validations.store'), ['value' => $normalizedInput])
        ->assertStatus(303);

    $this->actingAs($fixture['validator'])
        ->get(route('validator.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('last_result.outcome', TicketValidationOutcome::Accepted->value)
            ->where('last_result.details.seat_label', 'A2')
            ->has('recent', 3)
        );

    $serializedLogs = json_encode($capturedLogs, JSON_THROW_ON_ERROR);
    expect($serializedLogs)
        ->not->toContain($rawToken)
        ->not->toContain($qrTicket->code)
        ->not->toContain($manualTicket->code)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-TK-08', 'T-TK-09', 'T-TK-16', 'T-TK-19', 'T-TK-20', 'T-TK-24');

it('rejects malformed ticket validation inputs with 422 without recording validation rows', function (string $badValue): void {
    $fixture = makeValidatorHttpFixture();

    $this->actingAs($fixture['validator'])
        ->from(route('validator.dashboard'))
        ->post(route('validator.validations.store'), ['value' => $badValue])
        ->assertSessionHasErrors('value');

    $this->actingAs($fixture['validator'])
        ->postJson(route('validator.validations.store'), ['value' => $badValue])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('value');

    expect(TicketValidation::query()->count())->toBe(0);
})->with([
    'too short' => ['ABC'],
    'too long' => [str_repeat('A', 65)],
    'contains zero' => ['0000000000'],
    'contains forbidden letters O 1 I L' => ['O1IL234567'],
    'malformed RC1 prefix' => ['RC1.SHORTTOKEN'],
])->group('T-TK-17');

it('enforces 10/min manual-code failure limit without counting 422 errors and enforces 30/min general limit', function (): void {
    $fixture = makeValidatorHttpFixture();
    $validator = $fixture['validator'];

    // Malformed 422 requests must not consume the 10-per-minute manual-code failure bucket.
    for ($i = 0; $i < 12; $i++) {
        $this->actingAs($validator)
            ->postJson(route('validator.validations.store'), ['value' => '0000000000'])
            ->assertUnprocessable();
    }

    // 10 valid-format but nonexistent manual codes are allowed; the 11th returns 429.
    $unknownCodes = [
        '2222222222', '3333333333', '4444444444', '5555555555', '6666666666',
        '7777777777', '8888888888', '9999999999', 'AAAAAAAAAA', 'BBBBBBBBBB',
    ];

    foreach ($unknownCodes as $code) {
        $this->actingAs($validator)
            ->post(route('validator.validations.store'), ['value' => $code])
            ->assertStatus(303);
    }

    $manualBlocked = $this->actingAs($validator)
        ->post(route('validator.validations.store'), ['value' => 'CCCCCCCCCC']);
    $manualBlocked->assertTooManyRequests();
    expect((int) $manualBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // Clear limiter and verify accepted manual codes do not consume the 10/min manual-failure bucket.
    Cache::flush();
    $acceptedValidator = $validator;
    $startsAt = CarbonImmutable::now('UTC')->addMinutes(30);
    $acceptedShowtime = $fixture['showtime'];
    $acceptedShowtime->forceFill([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
    ])->save();
    $studio = $acceptedShowtime->studio;
    $studio->forceFill(['grid_cols' => 12])->save();
    $extraBooking = Booking::factory()
        ->for($fixture['customer'])
        ->for($acceptedShowtime)
        ->paid(CarbonImmutable::now('UTC')->subHours(2))
        ->create([
            'cinema_id' => $fixture['cinema']->id,
            'seat_count' => 10,
            'unit_price' => 45000,
            'total_amount' => 450000,
        ]);
    PaymentAttempt::factory()->for($extraBooking)->succeeded(CarbonImmutable::now('UTC')->subHours(2))->create();
    $extraTickets = [];
    foreach (range(3, 12) as $number) {
        $seat = new Seat([
            'studio_id' => $studio->id,
            'row_label' => 'A',
            'number' => $number,
            'grid_row' => 1,
            'grid_col' => $number,
        ]);
        $seat->is_enabled = true;
        $seat->save();
        $bookingSeat = $extraBooking->bookingSeats()->create([
            'showtime_id' => $acceptedShowtime->id,
            'studio_id' => $studio->id,
            'seat_id' => $seat->id,
            'expires_at' => CarbonImmutable::now('UTC')->addMinutes(10),
        ]);
        $extraTickets[] = Ticket::factory()->for($bookingSeat)->valid()->create();
    }

    $allValidTickets = array_merge($fixture['tickets'], $extraTickets);
    foreach ($allValidTickets as $validTicket) {
        $this->actingAs($acceptedValidator)
            ->post(route('validator.validations.store'), ['value' => $validTicket->code])
            ->assertStatus(303);
    }

    expect(Ticket::query()->whereIn('id', array_map(static fn (Ticket $t): int => $t->id, $allValidTickets))->where('status', TicketStatus::Used->value)->count())->toBe(12);

    // Clear limiter and verify general 30/min limit for QR scans.
    Cache::flush();
    $freshToken = 'RC1.'.str_repeat('A', 32);

    for ($i = 0; $i < 30; $i++) {
        $this->actingAs($validator)
            ->post(route('validator.validations.store'), ['value' => $freshToken])
            ->assertStatus(303);
    }

    $generalBlocked = $this->actingAs($validator)
        ->post(route('validator.validations.store'), ['value' => $freshToken]);
    $generalBlocked->assertTooManyRequests();
    expect((int) $generalBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);
})->group('T-TK-18');

it('scopes validator.history strictly to own validations with WIB date and outcome filters, no-store headers, and constant query count', function (): void {
    $dayOneUtc = CarbonImmutable::parse('2026-12-22 16:30:00', 'UTC'); // 2026-12-22 23:30 WIB
    $dayTwoUtc = CarbonImmutable::parse('2026-12-22 17:30:00', 'UTC'); // 2026-12-23 00:30 WIB
    $fixture = makeValidatorHttpFixture(startsAt: $dayTwoUtc->addMinutes(15), seatLabels: ['A1', 'A2']);
    $otherValidatorSameCinema = User::factory()->validator($fixture['cinema'])->create();

    $otherCinema = Cinema::factory()->create(['name' => 'CGV Living Plaza Jababeka']);
    $validatorOtherCinema = User::factory()->validator($otherCinema)->create();

    $ticketA1 = $fixture['tickets'][0];
    $ticketA2 = $fixture['tickets'][1];

    // Own validations on two different WIB dates.
    TicketValidation::query()->create([
        'ticket_id' => $ticketA1->id,
        'validator_user_id' => $fixture['validator']->id,
        'cinema_id' => $fixture['cinema']->id,
        'outcome' => TicketValidationOutcome::Accepted,
        'attempted_at' => $dayOneUtc,
    ]);
    TicketValidation::query()->create([
        'ticket_id' => null,
        'validator_user_id' => $fixture['validator']->id,
        'cinema_id' => $fixture['cinema']->id,
        'outcome' => TicketValidationOutcome::RejectedNotFound,
        'attempted_at' => $dayTwoUtc,
    ]);

    // Another validator's row at same cinema (must NOT appear).
    TicketValidation::query()->create([
        'ticket_id' => $ticketA2->id,
        'validator_user_id' => $otherValidatorSameCinema->id,
        'cinema_id' => $fixture['cinema']->id,
        'outcome' => TicketValidationOutcome::Accepted,
        'attempted_at' => $dayTwoUtc,
    ]);

    // Another cinema validator's row (must NOT appear).
    TicketValidation::query()->create([
        'ticket_id' => null,
        'validator_user_id' => $validatorOtherCinema->id,
        'cinema_id' => $otherCinema->id,
        'outcome' => TicketValidationOutcome::RejectedNotFound,
        'attempted_at' => $dayTwoUtc,
    ]);

    $allHistory = $this->actingAs($fixture['validator'])
        ->get(route('validator.history'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('validator/history')
            ->where('validations.meta.total', 2)
            ->has('validations.data', 2)
            ->where('validations.data.0.outcome', TicketValidationOutcome::RejectedNotFound->value)
            ->where('validations.data.0.film_title', null)
            ->where('validations.data.1.outcome', TicketValidationOutcome::Accepted->value)
            ->where('validations.data.1.film_title', 'Fajar di Jababeka')
            ->missing('validations.data.0.id')
            ->missing('validations.data.1.code')
        );

    expect((string) $allHistory->headers->get('Cache-Control'))->toContain('private')->toContain('no-store')
        ->and((string) $allHistory->getContent())->not->toContain('Rahasia Nama Pelanggan')
        ->and((string) $allHistory->getContent())->not->toContain('rahasia.pelanggan@example.com');

    // Filter by WIB date 2026-12-22 -> only dayOneUtc row (23:30 WIB).
    $this->actingAs($fixture['validator'])
        ->get(route('validator.history', ['date' => '2026-12-22']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.date', '2026-12-22')
            ->where('validations.meta.total', 1)
            ->where('validations.data.0.outcome', TicketValidationOutcome::Accepted->value)
        );

    // Filter by outcome rejected_not_found.
    $this->actingAs($fixture['validator'])
        ->get(route('validator.history', ['outcome' => TicketValidationOutcome::RejectedNotFound->value]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.outcome', TicketValidationOutcome::RejectedNotFound->value)
            ->where('validations.meta.total', 1)
            ->where('validations.data.0.outcome', TicketValidationOutcome::RejectedNotFound->value)
        );

    // Verify constant query count across 2 vs 10 rows.
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($fixture['validator'])->get(route('validator.history'))->assertOk();
    $twoRowQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    for ($i = 0; $i < 8; $i++) {
        TicketValidation::query()->create([
            'ticket_id' => $ticketA1->id,
            'validator_user_id' => $fixture['validator']->id,
            'cinema_id' => $fixture['cinema']->id,
            'outcome' => TicketValidationOutcome::RejectedAlreadyUsed,
            'attempted_at' => $dayTwoUtc->addSeconds($i + 1),
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($fixture['validator'])->get(route('validator.history'))->assertOk();
    $tenRowQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($tenRowQueries)->toBe($twoRowQueries)->and($tenRowQueries)->toBeLessThanOrEqual(12);

    // Cross-cinema ticket attempt via HTTP returns rejected_not_found and null ticket_id.
    $ticketA1->forceFill(['status' => TicketStatus::Valid->value, 'used_at' => null])->save();
    $this->actingAs($validatorOtherCinema)
        ->post(route('validator.validations.store'), ['value' => $ticketA1->code])
        ->assertStatus(303);

    $this->actingAs($validatorOtherCinema)
        ->get(route('validator.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('last_result.outcome', TicketValidationOutcome::RejectedNotFound->value)
            ->where('last_result.details', null)
        );
})->group('T-TK-11', 'T-TK-20');
