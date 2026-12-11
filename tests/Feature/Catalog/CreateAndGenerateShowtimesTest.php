<?php

declare(strict_types=1);

use App\Actions\Admin\CreateShowtime;
use App\Actions\Admin\GenerateShowtimes;
use App\Enums\DayType;
use App\Enums\StudioType;
use App\Exceptions\ShowtimeOverlapException;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\PricingRule;
use App\Models\Showtime;
use App\Models\Studio;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

it('creates showtimes with duration-derived ends_at, snapshot price, and 15-minute overlap guard', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 03:00:00', 'UTC'));

    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->nowShowing()->create(['duration_minutes' => 120]);

    PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekday,
        'price' => 45000,
    ]);
    PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekend,
        'price' => 55000,
    ]);

    /** @var CreateShowtime $action */
    $action = app(CreateShowtime::class);

    // 13:00 WIB -> 06:00 UTC (duration 120m => ends at 08:00 UTC / 15:00 WIB)
    $firstStart = CarbonImmutable::parse('2026-12-14 06:00:00', 'UTC');
    $first = $action->handle($studio, $film, $firstStart);

    expect($first->price_per_seat)->toBe(45000)
        ->and($first->ends_at->toIso8601String())->toBe($firstStart->addMinutes(120)->toIso8601String());

    // 14 minutes gap (15:14 WIB = 08:14 UTC) must be rejected
    expect(fn (): Showtime => $action->handle($studio, $film, CarbonImmutable::parse('2026-12-14 08:14:00', 'UTC')))
        ->toThrow(ShowtimeOverlapException::class);

    // Exactly 15 minutes gap (15:15 WIB = 08:15 UTC) is allowed
    $second = $action->handle($studio, $film, CarbonImmutable::parse('2026-12-14 08:15:00', 'UTC'));
    expect($second->id)->toBeGreaterThan($first->id);

    // Before release date rejected
    $comingSoon = Film::factory()->create(['release_date' => '2026-12-25']);
    expect(fn (): Showtime => $action->handle($studio, $comingSoon, CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC')))
        ->toThrow(InvalidArgumentException::class);
});

it('generates weekday and weekend showtime slots idempotently and skips past slots', function (): void {
    // 2026-12-12 is Saturday in WIB; 14:30 WIB = 07:30 UTC (10:00 and 13:00 WIB already passed; 16:00, 19:00, 22:00 remain)
    $frozenNowUtc = CarbonImmutable::parse('2026-12-12 07:30:00', 'UTC');
    $this->travelTo($frozenNowUtc);

    $cinema = Cinema::factory()->create();
    $disabledCinema = Cinema::factory()->disabled()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $disabledStudio = Studio::factory()->for($disabledCinema)->regular()->create();

    PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekday,
        'price' => 40000,
    ]);
    PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekend,
        'price' => 50000,
    ]);

    Film::factory()->nowShowing()->create(['duration_minutes' => 110]);
    Film::factory()->nowShowing()->create(['duration_minutes' => 120]);
    Film::factory()->comingSoon()->create(['duration_minutes' => 115]);

    $this->artisan('richie:generate-showtimes --days=3')
        ->assertSuccessful();

    // Day 0 (Sat, weekend): 3 remaining slots (16, 19, 22)
    // Day 1 (Sun, weekend): 5 slots (10, 13, 16, 19, 22)
    // Day 2 (Mon, weekday): 4 slots (13, 16, 19, 22)
    // Total = 12 showtimes, none on disabled studio
    expect(Showtime::query()->where('studio_id', $studio->id)->count())->toBe(12)
        ->and(Showtime::query()->where('studio_id', $disabledStudio->id)->count())->toBe(0);

    // Second run is idempotent
    /** @var GenerateShowtimes $generator */
    $generator = app(GenerateShowtimes::class);
    $secondRun = $generator->handle(3, $frozenNowUtc);

    expect($secondRun['created'])->toBe(0)
        ->and($secondRun['skipped_existing'])->toBe(12)
        ->and($secondRun['skipped_past'])->toBe(2)
        ->and(Showtime::query()->count())->toBe(12);
});

it('registers daily rolling showtimes schedule gated by DEMO_ROLLING_SHOWTIMES', function (): void {
    /** @var Schedule $schedule */
    $schedule = app(Schedule::class);
    $events = array_values(array_filter(
        $schedule->events(),
        static fn (Event $event): bool => is_string($event->command) && str_contains($event->command, 'richie:generate-showtimes --days=7'),
    ));

    expect($events)->toHaveCount(1)
        ->and($events[0]->timezone)->toBe('Asia/Jakarta')
        ->and($events[0]->expression)->toBe('0 2 * * *');

    config()->set('richie_cinema.demo_rolling_showtimes', false);
    expect($events[0]->filtersPass(app()))->toBeFalse();

    config()->set('richie_cinema.demo_rolling_showtimes', true);
    expect($events[0]->filtersPass(app()))->toBeTrue();
});
