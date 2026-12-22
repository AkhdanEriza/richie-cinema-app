<?php

declare(strict_types=1);

use App\Actions\Ticket\IssueTickets;
use App\Actions\Ticket\ValidateTicket;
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
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\Support\Concurrency\ConcurrencyHarness;

beforeEach(function (): void {
    config([
        'richie_cinema.ticket.token_key' => str_repeat('c3', 32),
        'richie_cinema.ticket_validation_window_before_minutes' => 60,
    ]);
});

/**
 * @return array{ticket: Ticket, validatorIds: list<int>}
 */
function makeConcurrentValidationFixture(int $validatorCount): array
{
    $cinema = Cinema::factory()->create(['slug' => 'aeon-tk-conc-'.Str::lower(Str::random(6))]);
    $studio = Studio::factory()->for($cinema)->create([
        'name' => 'Studio 1',
        'grid_rows' => 1,
        'grid_cols' => 2,
    ]);
    $seat = new Seat([
        'studio_id' => $studio->id,
        'row_label' => 'A',
        'number' => 1,
        'grid_row' => 1,
        'grid_col' => 1,
    ]);
    $seat->is_enabled = true;
    $seat->save();

    $film = Film::factory()->nowShowing()->create(['slug' => 'film-tk-conc-'.Str::lower(Str::random(6))]);
    $startsAt = CarbonImmutable::now('UTC')->addMinutes(30);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
        'price_per_seat' => 45000,
    ]);
    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->for($customer)->for($showtime)->paid()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
    ]);
    PaymentAttempt::factory()->for($booking)->succeeded()->create();

    /** @var Ticket $ticket */
    $ticket = app(IssueTickets::class)->handle($booking)->firstOrFail();

    $validatorIds = [];
    for ($i = 0; $i < $validatorCount; $i++) {
        $validatorIds[] = User::factory()->validator($cinema)->create()->id;
    }

    return [
        'ticket' => $ticket,
        'validatorIds' => $validatorIds,
    ];
}

it('accepts exactly one validation when two validators scan the same ticket concurrently', function (): void {
    $fixture = makeConcurrentValidationFixture(2);
    $code = $fixture['ticket']->code;
    $validatorIds = $fixture['validatorIds'];

    /** @var array<string, string> $results */
    $results = ConcurrencyHarness::run([
        'validator_1' => static fn (): string => app(ValidateTicket::class)->handle(
            User::query()->findOrFail($validatorIds[0]),
            $code,
        )->outcome->value,
        'validator_2' => static fn (): string => app(ValidateTicket::class)->handle(
            User::query()->findOrFail($validatorIds[1]),
            $code,
        )->outcome->value,
    ]);

    $counts = array_count_values(array_values($results));

    expect($counts[TicketValidationOutcome::Accepted->value] ?? 0)->toBe(1)
        ->and($counts[TicketValidationOutcome::RejectedAlreadyUsed->value] ?? 0)->toBe(1)
        ->and($fixture['ticket']->refresh()->status)->toBe(TicketStatus::Used)
        ->and(TicketValidation::query()->where('ticket_id', $fixture['ticket']->id)->count())->toBe(2)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-TK-10', 'T-TK-24');

it('accepts exactly one validation when five validators scan the same ticket in parallel', function (): void {
    $fixture = makeConcurrentValidationFixture(5);
    $code = $fixture['ticket']->code;
    $tasks = [];

    foreach ($fixture['validatorIds'] as $index => $validatorId) {
        $tasks['validator_'.$index] = static fn (): string => app(ValidateTicket::class)->handle(
            User::query()->findOrFail($validatorId),
            $code,
        )->outcome->value;
    }

    /** @var array<string, string> $results */
    $results = ConcurrencyHarness::run($tasks);
    $counts = array_count_values(array_values($results));

    expect($results)->toHaveCount(5)
        ->and($counts[TicketValidationOutcome::Accepted->value] ?? 0)->toBe(1)
        ->and($counts[TicketValidationOutcome::RejectedAlreadyUsed->value] ?? 0)->toBe(4)
        ->and($fixture['ticket']->refresh()->status)->toBe(TicketStatus::Used)
        ->and(TicketValidation::query()->where('ticket_id', $fixture['ticket']->id)->count())->toBe(5)
        ->and(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('PERF-06', 'T-TK-24');
