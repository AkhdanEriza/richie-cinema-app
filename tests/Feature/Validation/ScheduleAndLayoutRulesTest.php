<?php

declare(strict_types=1);

use App\Actions\Admin\CreateShowtime;
use App\Exceptions\ShowtimeOverlapException;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\Showtime;
use App\Models\Studio;
use App\Rules\DateRangeLimit;
use App\Rules\DateTimeWib;
use App\Rules\DateWib;
use App\Rules\NoShowtimeOverlap;
use App\Rules\ValidSeatLayout;
use App\Support\ShowtimeOverlapChecker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

it('validates boundary values for WIB dates, datetimes, and date ranges', function (string $field, mixed $value, array $rules, bool $expectedPasses): void {
    $validator = Validator::make([$field => $value], [$field => $rules]);

    expect($validator->passes())->toBe($expectedPasses);
})->with([
    'valid DateWib' => ['date', '2026-12-20', ['required', new DateWib], true],
    'leap day invalid in 2026' => ['date', '2026-02-29', ['required', new DateWib], false],
    'leap day valid in 2028' => ['date', '2028-02-29', ['required', new DateWib], true],
    'DateWib wrong separator' => ['date', '2026/12/20', ['required', new DateWib], false],
    'valid DateTimeWib' => ['starts_at', '2026-12-20T19:30', ['required', new DateTimeWib], true],
    'DateTimeWib invalid calendar day' => ['starts_at', '2026-02-30T19:30', ['required', new DateTimeWib], false],
    'DateTimeWib space separator fails' => ['starts_at', '2026-12-20 19:30', ['required', new DateTimeWib], false],
    'DateTimeWib invalid hour fails' => ['starts_at', '2026-12-20T24:00', ['required', new DateTimeWib], false],
])->group('T-VL-01');

it('validates showtime starts_at in WIB against past, max days ahead, and release_date and converts to UTC', function (): void {
    $nowWib = CarbonImmutable::create(2026, 12, 13, 14, 0, 0, 'Asia/Jakarta');
    $this->travelTo($nowWib->utc());

    $maxDays = (int) config('richie_cinema.showtime_max_days_ahead', 90);
    $releaseDate = CarbonImmutable::create(2026, 12, 15, 0, 0, 0, 'Asia/Jakarta');

    $rule = new DateTimeWib(
        notInPast: true,
        maxDaysAhead: $maxDays,
        notBeforeDate: $releaseDate,
    );

    $onRelease = '2026-12-15T10:00';
    expect(Validator::make(['starts_at' => $onRelease], ['starts_at' => ['required', $rule]])->passes())->toBeTrue()
        ->and(DateTimeWib::parseToUtc($onRelease)?->toIso8601String())->toBe('2026-12-15T03:00:00+00:00');

    $exactMax = $nowWib->addDays($maxDays)->format('Y-m-d\TH:i');
    expect(Validator::make(['starts_at' => $exactMax], ['starts_at' => ['required', $rule]])->passes())->toBeTrue();

    $past = $nowWib->subMinute()->format('Y-m-d\TH:i');
    expect(Validator::make(['starts_at' => $past], ['starts_at' => ['required', $rule]])->fails())->toBeTrue();

    $overMax = $nowWib->addDays($maxDays)->addMinute()->format('Y-m-d\TH:i');
    expect(Validator::make(['starts_at' => $overMax], ['starts_at' => ['required', $rule]])->fails())->toBeTrue();

    $beforeRelease = '2026-12-14T23:59';
    expect(Validator::make(['starts_at' => $beforeRelease], ['starts_at' => ['required', $rule]])->fails())->toBeTrue();
})->group('T-VL-12', 'T-VL-01');

it('rejects overlapping showtimes including cleaning gap in both NoShowtimeOverlap rule and CreateShowtime action', function (): void {
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create();
    $film = Film::factory()->create([
        'duration_minutes' => 120,
        'release_date' => '2026-12-01',
    ]);

    $existingStartUtc = CarbonImmutable::create(2026, 12, 20, 7, 0, 0, 'UTC'); // 14:00 WIB
    $existing = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $existingStartUtc,
        'ends_at' => $existingStartUtc->addMinutes(120), // 16:00 WIB
    ]);

    // Soft-deleted showtime at 10:00-12:00 WIB should NOT cause conflict
    $deletedStartUtc = CarbonImmutable::create(2026, 12, 20, 3, 0, 0, 'UTC');
    Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $deletedStartUtc,
        'ends_at' => $deletedStartUtc->addMinutes(120),
        'deleted_at' => now(),
    ]);

    $checker = app(ShowtimeOverlapChecker::class);
    $rule = new NoShowtimeOverlap($studio, $film, $checker);

    // 16:14 WIB overlaps 15-min cleaning gap after 16:00 WIB
    expect(Validator::make(['starts_at' => '2026-12-20T16:14'], ['starts_at' => [$rule]])->fails())->toBeTrue();

    // 11:46 WIB + 120m = 13:46 WIB overlaps 15-min cleaning gap before 14:00 WIB
    expect(Validator::make(['starts_at' => '2026-12-20T11:46'], ['starts_at' => [$rule]])->fails())->toBeTrue();

    // CreateShowtime action also enforces the exact same overlap check in transaction
    /** @var CreateShowtime $createAction */
    $createAction = app(CreateShowtime::class);
    expect(fn () => $createAction->handle($studio, $film, DateTimeWib::parseToUtc('2026-12-20T16:14') ?? throw new RuntimeException, 50000))
        ->toThrow(ShowtimeOverlapException::class);

    // 16:15 WIB is exact cleaning gap boundary -> allowed
    expect(Validator::make(['starts_at' => '2026-12-20T16:15'], ['starts_at' => [$rule]])->passes())->toBeTrue();

    // 10:00 WIB overlaps only soft-deleted showtime -> allowed
    expect(Validator::make(['starts_at' => '2026-12-20T10:00'], ['starts_at' => [$rule]])->passes())->toBeTrue();

    // Ignoring self ID during edit passes
    $editRule = new NoShowtimeOverlap($studio, $film, $checker, $existing->id);
    expect(Validator::make(['starts_at' => '2026-12-20T14:00'], ['starts_at' => [$editRule]])->passes())->toBeTrue();
})->group('T-VL-13');

it('validates studio seat layout bounds, duplicates, and 400 seat maximum', function (): void {
    $validSeats = [
        ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => true],
        ['row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 2, 'is_enabled' => false],
    ];

    expect(Validator::make(['seats' => $validSeats], ['seats' => ['required', new ValidSeatLayout(10, 10)]])->passes())->toBeTrue();

    $duplicateLabel = [
        ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => true],
        ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 2, 'is_enabled' => true],
    ];
    expect(Validator::make(['seats' => $duplicateLabel], ['seats' => ['required', new ValidSeatLayout(10, 10)]])->fails())->toBeTrue();

    $duplicatePosition = [
        ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => true],
        ['row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => true],
    ];
    expect(Validator::make(['seats' => $duplicatePosition], ['seats' => ['required', new ValidSeatLayout(10, 10)]])->fails())->toBeTrue();

    $outOfBounds = [
        ['row_label' => 'A', 'number' => 1, 'grid_row' => 11, 'grid_col' => 1, 'is_enabled' => true],
    ];
    expect(Validator::make(['seats' => $outOfBounds], ['seats' => ['required', new ValidSeatLayout(10, 10)]])->fails())->toBeTrue();

    $explicitNullEnabled = [
        ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => null],
    ];
    expect(Validator::make(['seats' => $explicitNullEnabled], ['seats' => ['required', new ValidSeatLayout(10, 10)]])->fails())->toBeTrue();

    $omittedEnabled = [
        ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1],
    ];
    expect(Validator::make(['seats' => $omittedEnabled], ['seats' => ['required', new ValidSeatLayout(10, 10)]])->passes())->toBeTrue();

    $seats400 = [];
    for ($r = 1; $r <= 20; $r++) {
        $rowLabel = chr(64 + $r);
        for ($c = 1; $c <= 20; $c++) {
            $seats400[] = ['row_label' => $rowLabel, 'number' => $c, 'grid_row' => $r, 'grid_col' => $c, 'is_enabled' => true];
        }
    }
    expect(Validator::make(['seats' => $seats400], ['seats' => ['required', new ValidSeatLayout(20, 21)]])->passes())->toBeTrue();

    $seats401 = $seats400;
    $seats401[] = ['row_label' => 'U', 'number' => 1, 'grid_row' => 21, 'grid_col' => 1, 'is_enabled' => true];
    expect(Validator::make(['seats' => $seats401], ['seats' => ['required', new ValidSeatLayout(21, 21)]])->fails())->toBeTrue();
})->group('T-VL-14', 'T-VL-01');

it('validates report date ranges for order, calendar validity, and max 366 days', function (): void {
    $from = '2026-01-01';
    $maxDays = (int) config('richie_cinema.report_max_days', 366);

    $rulesFor = static fn (string $fromDate): array => [
        'from' => ['required', new DateWib],
        'to' => ['required', new DateWib, new DateRangeLimit($fromDate, $maxDays)],
    ];

    // Same day (1 day) and exact 366 inclusive days pass
    expect(Validator::make(['from' => $from, 'to' => '2026-01-01'], $rulesFor($from))->passes())->toBeTrue();
    expect(Validator::make(['from' => $from, 'to' => '2027-01-01'], $rulesFor($from))->passes())->toBeTrue();

    // to < from fails
    expect(Validator::make(['from' => $from, 'to' => '2025-12-31'], $rulesFor($from))->fails())->toBeTrue();

    // 367 inclusive days (> 366) fails
    expect(Validator::make(['from' => $from, 'to' => '2027-01-02'], $rulesFor($from))->fails())->toBeTrue();

    // Invalid calendar date fails
    expect(Validator::make(['from' => $from, 'to' => '2026-02-30'], $rulesFor($from))->fails())->toBeTrue();
})->group('T-VL-15', 'T-VL-01');

it('rejects 200 KB inputs on date and datetime rules without ReDoS', function (): void {
    $start = hrtime(true);
    $huge = str_repeat('2026-', 40 * 1024);

    expect(Validator::make(['date' => $huge], ['date' => ['required', new DateWib]])->fails())->toBeTrue()
        ->and(Validator::make(['starts_at' => $huge], ['starts_at' => ['required', new DateTimeWib]])->fails())->toBeTrue();

    $elapsedMs = (hrtime(true) - $start) / 1_000_000;
    expect($elapsedMs)->toBeLessThan(500.0);
})->group('T-VL-16');
