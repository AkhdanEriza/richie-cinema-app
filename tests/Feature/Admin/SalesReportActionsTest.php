<?php

declare(strict_types=1);

use App\Actions\Admin\ExportSalesReport;
use App\Actions\Admin\GetSalesReport;
use App\Authorization\CinemaScope;
use App\Enums\AuditCategory;
use App\Enums\StudioType;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\User;
use App\Support\CsvCellSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * @param  array<string, mixed>  $overrides
 * @return array{
 *     from: string,
 *     to: string,
 *     cinema: string|null,
 *     film: string|null,
 *     studio_type: string|null,
 *     view: string,
 *     sort: string,
 *     direction: string,
 *     page: int,
 *     per_page: int,
 * }
 */
function reportFilters(array $overrides = []): array
{
    return array_merge([
        'from' => '2026-12-01',
        'to' => '2026-12-03',
        'cinema' => null,
        'film' => null,
        'studio_type' => null,
        'view' => 'summary',
        'sort' => 'day',
        'direction' => 'asc',
        'page' => 1,
        'per_page' => 20,
    ], $overrides);
}

/**
 * @return list<Seat>
 */
function seedStudioSeats(Studio $studio, int $enabledCount, int $disabledCount = 0): array
{
    $seats = [];
    $col = 1;

    for ($i = 0; $i < $enabledCount; $i++) {
        $seat = new Seat;
        $seat->forceFill([
            'studio_id' => $studio->id,
            'row_label' => 'A',
            'number' => $col,
            'grid_row' => 1,
            'grid_col' => $col,
            'is_enabled' => true,
        ])->save();
        $seats[] = $seat;
        $col++;
    }

    for ($i = 0; $i < $disabledCount; $i++) {
        $seat = new Seat;
        $seat->forceFill([
            'studio_id' => $studio->id,
            'row_label' => 'A',
            'number' => $col,
            'grid_row' => 1,
            'grid_col' => $col,
            'is_enabled' => false,
        ])->save();
        $seats[] = $seat;
        $col++;
    }

    return $seats;
}

function attachPaidTicket(Booking $booking, Seat $seat, TicketStatus $ticketStatus): void
{
    $claim = new BookingSeat;
    $claim->forceFill([
        'booking_id' => $booking->id,
        'showtime_id' => $booking->showtime_id,
        'studio_id' => $seat->studio_id,
        'seat_id' => $seat->id,
        'is_active' => 1,
        'expires_at' => null,
        'released_at' => null,
    ])->save();

    $ticket = Ticket::factory()->create([
        'booking_seat_id' => $claim->id,
        'status' => $ticketStatus,
        'used_at' => $ticketStatus === TicketStatus::Used ? now() : null,
    ]);

    expect($ticket->exists)->toBeTrue();
}

it('calculates revenue, tickets, orders, average order value, conversion, and attendance accurately', function (): void {
    $nowWib = CarbonImmutable::create(2026, 12, 4, 10, 0, 0, 'Asia/Jakarta');
    $this->travelTo($nowWib->utc());

    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create(['type' => StudioType::Regular]);
    $seats = seedStudioSeats($studio, 10, 2);
    $film = Film::factory()->create(['title' => 'Laskar Fajar']);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 2, 10, 0, 0, 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 2, 12, 0, 0, 'Asia/Jakarta')->utc(),
        'price_per_seat' => 50000,
    ]);

    $customer1 = User::factory()->create();
    $customer2 = User::factory()->create();
    $customer3 = User::factory()->create();
    $customer4 = User::factory()->create();
    $customer5 = User::factory()->create();

    $paid1 = Booking::factory()->for($customer1)->for($showtime)->paid()->create([
        'seat_count' => 2,
        'unit_price' => 50000,
        'total_amount' => 100000,
        'paid_at' => CarbonImmutable::create(2026, 12, 1, 14, 0, 0, 'Asia/Jakarta')->utc(),
        'created_at' => CarbonImmutable::create(2026, 12, 1, 13, 55, 0, 'Asia/Jakarta')->utc(),
    ]);
    attachPaidTicket($paid1, $seats[0], TicketStatus::Used);
    attachPaidTicket($paid1, $seats[1], TicketStatus::Valid);

    $paid2 = Booking::factory()->for($customer2)->for($showtime)->paid()->create([
        'seat_count' => 3,
        'unit_price' => 50000,
        'total_amount' => 150000,
        'paid_at' => CarbonImmutable::create(2026, 12, 2, 11, 0, 0, 'Asia/Jakarta')->utc(),
        'created_at' => CarbonImmutable::create(2026, 12, 2, 10, 55, 0, 'Asia/Jakarta')->utc(),
    ]);
    attachPaidTicket($paid2, $seats[2], TicketStatus::Used);
    attachPaidTicket($paid2, $seats[3], TicketStatus::Used);
    attachPaidTicket($paid2, $seats[4], TicketStatus::Valid);

    // Non-paid bookings must be excluded from revenue/tickets/orders (T-RP-02)
    Booking::factory()->for($customer3)->for($showtime)->pendingPayment()->create([
        'seat_count' => 1,
        'unit_price' => 50000,
        'total_amount' => 50000,
        'created_at' => CarbonImmutable::create(2026, 12, 2, 12, 0, 0, 'Asia/Jakarta')->utc(),
    ]);
    Booking::factory()->for($customer4)->for($showtime)->expired()->create([
        'seat_count' => 2,
        'unit_price' => 50000,
        'total_amount' => 100000,
        'created_at' => CarbonImmutable::create(2026, 12, 2, 12, 10, 0, 'Asia/Jakarta')->utc(),
    ]);
    Booking::factory()->for($customer5)->for($showtime)->cancelled()->create([
        'seat_count' => 1,
        'unit_price' => 50000,
        'total_amount' => 50000,
        'created_at' => CarbonImmutable::create(2026, 12, 2, 12, 20, 0, 'Asia/Jakarta')->utc(),
    ]);

    $result = app(GetSalesReport::class)->handle(CinemaScope::all(), reportFilters());

    expect($result['summary'])->toMatchArray([
        'revenue' => 250000,
        'tickets_sold' => 5,
        'paid_orders' => 2,
        'average_order_value' => 125000,
        'total_sold_showtimes' => 5,
        'total_capacity' => 10,
        'occupancy_percent' => 50.0,
        'conversion_paid_count' => 2,
        'conversion_finalized_count' => 4,
        'payment_conversion_percent' => 50.0,
        'used_tickets' => 3,
        'issued_tickets' => 5,
        'attendance_rate_percent' => 60.0,
    ]);
})->group('T-RP-01', 'T-RP-02');

it('buckets paid_at accurately across WIB midnight boundaries', function (): void {
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create();
    $film = Film::factory()->create();
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 10, 12, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    // 2026-12-01 23:30 WIB (previous UTC date boundary check for 2026-12-02)
    Booking::factory()->for($showtime)->paid()->create([
        'seat_count' => 1,
        'unit_price' => 40000,
        'total_amount' => 40000,
        'paid_at' => CarbonImmutable::create(2026, 12, 1, 23, 30, 0, 'Asia/Jakarta')->utc(),
    ]);
    // 2026-12-02 00:30 WIB = 2026-12-01 17:30 UTC
    Booking::factory()->for($showtime)->paid()->create([
        'seat_count' => 2,
        'unit_price' => 40000,
        'total_amount' => 80000,
        'paid_at' => CarbonImmutable::create(2026, 12, 2, 0, 30, 0, 'Asia/Jakarta')->utc(),
    ]);
    // 2026-12-02 23:30 WIB = 2026-12-02 16:30 UTC
    Booking::factory()->for($showtime)->paid()->create([
        'seat_count' => 1,
        'unit_price' => 50000,
        'total_amount' => 50000,
        'paid_at' => CarbonImmutable::create(2026, 12, 2, 23, 30, 0, 'Asia/Jakarta')->utc(),
    ]);
    // 2026-12-03 00:30 WIB (must not be counted in 2026-12-02)
    Booking::factory()->for($showtime)->paid()->create([
        'seat_count' => 1,
        'unit_price' => 60000,
        'total_amount' => 60000,
        'paid_at' => CarbonImmutable::create(2026, 12, 3, 0, 30, 0, 'Asia/Jakarta')->utc(),
    ]);

    $result = app(GetSalesReport::class)->handle(CinemaScope::all(), reportFilters([
        'from' => '2026-12-02',
        'to' => '2026-12-02',
    ]));

    expect($result['daily_series'])->toBe([
        ['day' => '2026-12-02', 'revenue' => 130000, 'tickets' => 3, 'orders' => 2],
    ]);
    expect($result['summary']['revenue'])->toBe(130000)
        ->and($result['summary']['tickets_sold'])->toBe(3)
        ->and($result['summary']['paid_orders'])->toBe(2);
})->group('T-RP-03');

it('assigns late-night showtimes crossing midnight to their start date and handles separate time bases', function (): void {
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create();
    seedStudioSeats($studio, 10, 4);
    $film = Film::factory()->create();

    // Starts 2026-12-02 23:00 WIB, ends 2026-12-03 01:00 WIB
    $lateNightShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 2, 23, 0, 0, 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 3, 1, 0, 0, 'Asia/Jakarta')->utc(),
        'price_per_seat' => 50000,
    ]);

    // Paid on 2026-12-01 (outside the 2026-12-02 report window) for a showtime starting 2026-12-02
    Booking::factory()->for($lateNightShowtime)->paid()->create([
        'seat_count' => 2,
        'unit_price' => 50000,
        'total_amount' => 100000,
        'paid_at' => CarbonImmutable::create(2026, 12, 1, 15, 0, 0, 'Asia/Jakarta')->utc(),
    ]);
    // Second booking on same showtime ensures studio capacity is not multiplied
    Booking::factory()->for($lateNightShowtime)->paid()->create([
        'seat_count' => 3,
        'unit_price' => 50000,
        'total_amount' => 150000,
        'paid_at' => CarbonImmutable::create(2026, 12, 1, 16, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    $summaryDay2 = app(GetSalesReport::class)->handle(CinemaScope::all(), reportFilters([
        'from' => '2026-12-02',
        'to' => '2026-12-02',
        'view' => 'summary',
    ]));

    // Revenue is 0 on Dec 2 (paid_at was Dec 1), occupancy is 5/10 = 50% (starts_at is Dec 2)
    expect($summaryDay2['summary']['revenue'])->toBe(0)
        ->and($summaryDay2['summary']['total_sold_showtimes'])->toBe(5)
        ->and($summaryDay2['summary']['total_capacity'])->toBe(10)
        ->and($summaryDay2['summary']['occupancy_percent'])->toBe(50.0);

    $showtimesDay2 = app(GetSalesReport::class)->handle(CinemaScope::all(), reportFilters([
        'from' => '2026-12-02',
        'to' => '2026-12-02',
        'view' => 'showtimes',
    ]));
    $showtimesDay3 = app(GetSalesReport::class)->handle(CinemaScope::all(), reportFilters([
        'from' => '2026-12-03',
        'to' => '2026-12-03',
        'view' => 'showtimes',
    ]));

    expect($showtimesDay2['showtimes_report']['data'])->toHaveCount(1)
        ->and($showtimesDay2['showtimes_report']['data'][0]['capacity'])->toBe(10)
        ->and($showtimesDay2['showtimes_report']['data'][0]['sold'])->toBe(5)
        ->and($showtimesDay2['showtimes_report']['data'][0]['occupancy_percent'])->toBe(50.0)
        ->and($showtimesDay3['showtimes_report']['data'])->toHaveCount(0);
})->group('T-RP-04', 'T-RP-05');

it('fills days without sales with zero and handles completely empty periods', function (): void {
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create();
    $film = Film::factory()->create();
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 2, 14, 0, 0, 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 2, 16, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    Booking::factory()->for($showtime)->paid()->create([
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
        'paid_at' => CarbonImmutable::create(2026, 12, 2, 12, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    $result = app(GetSalesReport::class)->handle(CinemaScope::all(), reportFilters([
        'from' => '2026-12-01',
        'to' => '2026-12-03',
    ]));

    expect($result['daily_series'])->toBe([
        ['day' => '2026-12-01', 'revenue' => 0, 'tickets' => 0, 'orders' => 0],
        ['day' => '2026-12-02', 'revenue' => 45000, 'tickets' => 1, 'orders' => 1],
        ['day' => '2026-12-03', 'revenue' => 0, 'tickets' => 0, 'orders' => 0],
    ]);

    $descResult = app(GetSalesReport::class)->handle(CinemaScope::all(), reportFilters([
        'from' => '2026-12-01',
        'to' => '2026-12-03',
        'direction' => 'desc',
    ]));

    expect($descResult['daily_series'])->toBe([
        ['day' => '2026-12-03', 'revenue' => 0, 'tickets' => 0, 'orders' => 0],
        ['day' => '2026-12-02', 'revenue' => 45000, 'tickets' => 1, 'orders' => 1],
        ['day' => '2026-12-01', 'revenue' => 0, 'tickets' => 0, 'orders' => 0],
    ]);

    $empty = app(GetSalesReport::class)->handle(CinemaScope::all(), reportFilters([
        'from' => '2026-11-01',
        'to' => '2026-11-02',
    ]));

    expect($empty['summary']['revenue'])->toBe(0)
        ->and($empty['summary']['paid_orders'])->toBe(0)
        ->and($empty['summary']['average_order_value'])->toBe(0)
        ->and($empty['summary']['occupancy_percent'])->toBe(0.0)
        ->and($empty['summary']['payment_conversion_percent'])->toBeNull()
        ->and($empty['summary']['attendance_rate_percent'])->toBeNull()
        ->and($empty['daily_series'])->toHaveCount(2);
})->group('T-RP-09');

it('enforces cinema scope for cinema admin and supports filtering and combined views for super admin', function (): void {
    $cinemaA = Cinema::factory()->create(['slug' => 'bioskop-a', 'name' => 'Bioskop A']);
    $cinemaB = Cinema::factory()->create(['slug' => 'bioskop-b', 'name' => 'Bioskop B']);
    $studioA = Studio::factory()->for($cinemaA)->create();
    $studioB = Studio::factory()->for($cinemaB)->create();
    seedStudioSeats($studioA, 10);
    seedStudioSeats($studioB, 10);
    $film = Film::factory()->create();

    $showtimeA = Showtime::factory()->for($cinemaA)->for($studioA)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 2, 10, 0, 0, 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 2, 12, 0, 0, 'Asia/Jakarta')->utc(),
    ]);
    $showtimeB = Showtime::factory()->for($cinemaB)->for($studioB)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 2, 10, 0, 0, 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 2, 12, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    Booking::factory()->for($showtimeA)->paid()->create([
        'seat_count' => 2,
        'unit_price' => 40000,
        'total_amount' => 80000,
        'paid_at' => CarbonImmutable::create(2026, 12, 2, 9, 0, 0, 'Asia/Jakarta')->utc(),
    ]);
    Booking::factory()->for($showtimeB)->paid()->create([
        'seat_count' => 3,
        'unit_price' => 50000,
        'total_amount' => 150000,
        'paid_at' => CarbonImmutable::create(2026, 12, 2, 9, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    // Cinema Admin A asking for Cinema B and cinemas view is forced to Cinema A summary
    $adminAResult = app(GetSalesReport::class)->handle(CinemaScope::cinema($cinemaA->id), reportFilters([
        'cinema' => $cinemaB->slug,
        'view' => 'cinemas',
    ]));

    expect($adminAResult['view'])->toBe('summary')
        ->and($adminAResult['can_view_cinemas'])->toBeFalse()
        ->and($adminAResult['options']['cinemas'])->toBe([])
        ->and($adminAResult['summary']['revenue'])->toBe(80000);

    // Super Admin combined and filtered
    $superAll = app(GetSalesReport::class)->handle(CinemaScope::all(), reportFilters([
        'view' => 'cinemas',
        'sort' => 'revenue',
        'direction' => 'desc',
    ]));
    expect($superAll['cinemas_report'])->toHaveCount(2)
        ->and($superAll['cinemas_report'][0]['slug'])->toBe('bioskop-b')
        ->and($superAll['cinemas_report'][0]['revenue'])->toBe(150000)
        ->and($superAll['cinemas_report'][1]['slug'])->toBe('bioskop-a')
        ->and($superAll['cinemas_report'][1]['revenue'])->toBe(80000);

    $superFiltered = app(GetSalesReport::class)->handle(CinemaScope::all(), reportFilters([
        'cinema' => $cinemaB->slug,
    ]));
    expect($superFiltered['summary']['revenue'])->toBe(150000);
})->group('T-RP-06', 'T-RP-07');

it('keeps soft-deleted films and showtimes visible in historical reports and filter options', function (): void {
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create();
    seedStudioSeats($studio, 10);

    $film = Film::factory()->create(['title' => 'Film Lama Terhapus', 'slug' => 'film-lama-terhapus']);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 2, 13, 0, 0, 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 2, 15, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    Booking::factory()->for($showtime)->paid()->create([
        'seat_count' => 2,
        'unit_price' => 45000,
        'total_amount' => 90000,
        'paid_at' => CarbonImmutable::create(2026, 12, 2, 11, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    $showtime->delete();
    $film->delete();

    $filmsResult = app(GetSalesReport::class)->handle(CinemaScope::all(), reportFilters([
        'view' => 'films',
        'film' => 'film-lama-terhapus',
    ]));

    expect($filmsResult['films_report'])->toHaveCount(1)
        ->and($filmsResult['films_report'][0]['title'])->toBe('Film Lama Terhapus')
        ->and($filmsResult['films_report'][0]['is_deleted'])->toBeTrue()
        ->and($filmsResult['films_report'][0]['revenue'])->toBe(90000)
        ->and(collect($filmsResult['options']['films'])->firstWhere('slug', 'film-lama-terhapus')['is_deleted'])->toBeTrue();

    $showtimesResult = app(GetSalesReport::class)->handle(CinemaScope::all(), reportFilters([
        'view' => 'showtimes',
    ]));

    expect($showtimesResult['showtimes_report']['data'])->toHaveCount(1)
        ->and($showtimesResult['showtimes_report']['data'][0]['film_title'])->toBe('Film Lama Terhapus')
        ->and($showtimesResult['showtimes_report']['data'][0]['film_is_deleted'])->toBeTrue()
        ->and($showtimesResult['showtimes_report']['data'][0]['showtime_is_deleted'])->toBeTrue();
})->group('T-RP-10');

it('executes a constant query count within budget across small and large datasets', function (string $view): void {
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create();
    seedStudioSeats($studio, 20);
    $film = Film::factory()->create();
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 2, 13, 0, 0, 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 2, 15, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    Booking::factory()->count(3)->for($showtime)->paid()->create([
        'seat_count' => 1,
        'unit_price' => 40000,
        'total_amount' => 40000,
        'paid_at' => CarbonImmutable::create(2026, 12, 2, 10, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    $action = app(GetSalesReport::class);
    $filters = reportFilters(['view' => $view]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $action->handle(CinemaScope::all(), $filters);
    $smallCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    $extra = [];
    for ($i = 0; $i < 297; $i++) {
        $customer = User::factory()->create();
        $extra[] = Booking::factory()->for($customer)->for($showtime)->paid()->make([
            'seat_count' => 1,
            'unit_price' => 40000,
            'total_amount' => 40000,
            'paid_at' => CarbonImmutable::create(2026, 12, 2, 10, 0, 0, 'Asia/Jakarta')->utc(),
            'is_pending' => null,
        ])->getAttributes();
    }
    foreach (array_chunk($extra, 100) as $chunk) {
        DB::table('bookings')->insert($chunk);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $action->handle(CinemaScope::all(), $filters);
    $largeCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($smallCount)->toBeLessThanOrEqual(10)
        ->and($largeCount)->toBeLessThanOrEqual(10)
        ->and($largeCount)->toBe($smallCount);
})->with(['summary', 'films', 'cinemas', 'showtimes'])->group('T-RP-11');

it('uses IDX-10 composite index when explaining scoped daily revenue query', function (): void {
    $cinemaA = Cinema::factory()->create();
    $cinemaB = Cinema::factory()->create();
    $studioA = Studio::factory()->for($cinemaA)->create();
    $studioB = Studio::factory()->for($cinemaB)->create();
    $film = Film::factory()->create();
    $showtimeA = Showtime::factory()->for($cinemaA)->for($studioA)->for($film)->create();
    $showtimeB = Showtime::factory()->for($cinemaB)->for($studioB)->for($film)->create();

    for ($i = 0; $i < 15; $i++) {
        Booking::factory()->for($showtimeA)->paid()->create([
            'paid_at' => CarbonImmutable::create(2026, 10, 1 + $i, 10, 0, 0, 'Asia/Jakarta')->utc(),
        ]);
        Booking::factory()->for($showtimeB)->paid()->create([
            'paid_at' => CarbonImmutable::create(2026, 12, 1, 10, 0, 0, 'Asia/Jakarta')->utc(),
        ]);
        Booking::factory()->for($showtimeA)->expired()->create();
    }

    DB::statement('ANALYZE TABLE bookings');

    $action = app(GetSalesReport::class);
    [$startUtc, $endUtc] = $action->periodBoundsUtc('2026-12-01', '2026-12-03');
    $query = $action->dailySalesQuery($startUtc, $endUtc, $cinemaA->id, null, null);

    $explainRows = DB::select('EXPLAIN '.$query->toSql(), $query->getBindings());

    expect($explainRows)->not->toBeEmpty()
        ->and($explainRows[0]->key)->toBe('bookings_cinema_id_status_paid_at_index');
})->group('T-RP-12');

it('sanitizes csv formula injection prefixes on all dangerous characters', function (string $input, string $expected): void {
    expect(CsvCellSanitizer::sanitize($input))->toBe($expected);
})->with([
    'equals' => ['=CMD|"/C calc"!A0', "'=CMD|\"/C calc\"!A0"],
    'plus' => ['+SUM(A1:A2)', "'+SUM(A1:A2)"],
    'minus' => ['-1+1', "'-1+1"],
    'at' => ['@SUM(1+1)', "'@SUM(1+1)"],
    'tab' => ["\t=1", "'\t=1"],
    'cr' => ["\r=1", "'\r=1"],
    'lf' => ["\n=1", "'\n=1"],
    'safe text' => ['Film Biasa', 'Film Biasa'],
])->group('T-RP-14');

it('streams csv with BOM, no personal data, formula protection, and truncation at configured max rows', function (): void {
    config()->set('richie_cinema.report_export_max_rows', 2);

    $cinema = Cinema::factory()->create(['slug' => 'bioskop-a', 'name' => 'Bioskop A']);
    $studio = Studio::factory()->for($cinema)->create();
    seedStudioSeats($studio, 10);
    $film = Film::factory()->create(['title' => '=SUM(1,2) Bahaya']);

    $s1 = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 1, 10, 0, 0, 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 1, 12, 0, 0, 'Asia/Jakarta')->utc(),
    ]);
    $s2 = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 2, 10, 0, 0, 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 2, 12, 0, 0, 'Asia/Jakarta')->utc(),
    ]);
    Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 3, 10, 0, 0, 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 3, 12, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    $customer = User::factory()->create([
        'name' => 'Nama Rahasia Pelanggan',
        'email' => 'rahasia-pelanggan@example.test',
    ]);
    Booking::factory()->for($customer)->for($s1)->paid()->create([
        'seat_count' => 2,
        'unit_price' => 50000,
        'total_amount' => 100000,
        'paid_at' => CarbonImmutable::create(2026, 12, 1, 9, 0, 0, 'Asia/Jakarta')->utc(),
    ]);
    Booking::factory()->for($customer)->for($s2)->paid()->create([
        'seat_count' => 1,
        'unit_price' => 50000,
        'total_amount' => 50000,
        'paid_at' => CarbonImmutable::create(2026, 12, 2, 9, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    $actor = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $request = Request::create('/admin/reports/sales/export', 'GET');
    $response = app(ExportSalesReport::class)->handle(
        $actor,
        CinemaScope::all(),
        reportFilters(['view' => 'showtimes']),
        $request,
    );

    ob_start();
    $response->sendContent();
    $content = (string) ob_get_clean();

    expect(str_starts_with($content, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($content)->toContain("'=SUM(1,2) Bahaya")
        ->and($content)->toContain('100000')
        ->and($content)->not->toContain('100.000')
        ->and($content)->not->toContain('Nama Rahasia Pelanggan')
        ->and($content)->not->toContain('rahasia-pelanggan@example.test')
        ->and($content)->toContain('Data terpotong pada batas 2 baris. Persempit periode laporan untuk melihat seluruh data.');

    $lines = array_values(array_filter(explode("\n", trim(substr($content, 3)))));
    expect($lines)->toHaveCount(4); // header + 2 data rows + truncation notice

    $audit = AuditLog::query()
        ->where('event', 'data.report_exported')
        ->where('actor_user_id', $actor->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Data)
        ->and($audit?->metadata)->toMatchArray([
            'view' => 'showtimes',
            'from' => '2026-12-01',
            'to' => '2026-12-03',
            'filename' => 'richie-cinema-laporan-semua-bioskop-2026-12-01-2026-12-03.csv',
        ]);
})->group('T-RP-13', 'T-RP-14', 'T-RP-15', 'T-RP-17');
