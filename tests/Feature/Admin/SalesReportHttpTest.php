<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Cache::flush();
});

function createEnabledSeat(Studio $studio): Seat
{
    $seat = new Seat;
    $seat->forceFill([
        'studio_id' => $studio->id,
        'row_label' => 'A',
        'number' => 1,
        'grid_row' => 1,
        'grid_col' => 1,
        'is_enabled' => true,
    ])->save();

    return $seat;
}

it('renders scoped sales report for cinema admin and ignores spoofed cinema query', function (): void {
    $cinemaA = Cinema::factory()->create(['slug' => 'bioskop-a', 'name' => 'Bioskop A']);
    $cinemaB = Cinema::factory()->create(['slug' => 'bioskop-b', 'name' => 'Bioskop B']);
    $studioA = Studio::factory()->for($cinemaA)->create();
    $studioB = Studio::factory()->for($cinemaB)->create();
    createEnabledSeat($studioA);
    createEnabledSeat($studioB);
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
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
        'paid_at' => CarbonImmutable::create(2026, 12, 2, 9, 0, 0, 'Asia/Jakarta')->utc(),
    ]);
    Booking::factory()->for($showtimeB)->paid()->create([
        'seat_count' => 2,
        'unit_price' => 50000,
        'total_amount' => 100000,
        'paid_at' => CarbonImmutable::create(2026, 12, 2, 9, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    $cinemaAdminA = User::factory()->cinemaAdmin($cinemaA)->withTwoFactor()->create();
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();

    $response = $this->actingAs($cinemaAdminA)
        ->get(route('admin.reports.sales', [
            'from' => '2026-12-01',
            'to' => '2026-12-03',
            'cinema' => $cinemaB->slug,
            'view' => 'cinemas',
        ]));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/reports/sales')
            ->where('view', 'summary')
            ->where('can_view_cinemas', false)
            ->where('summary.revenue', 45000)
            ->where('summary.tickets_sold', 1)
            ->has('options.cinemas', 0)
        );

    $cacheControl = (string) $response->headers->get('Cache-Control');
    expect($cacheControl)->toContain('private')->toContain('no-store');

    $this->actingAs($superAdmin)
        ->get(route('admin.reports.sales', [
            'from' => '2026-12-01',
            'to' => '2026-12-03',
            'cinema' => $cinemaB->slug,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/reports/sales')
            ->where('can_view_cinemas', true)
            ->where('summary.revenue', 100000)
            ->has('options.cinemas', 2)
        );

    $this->actingAs($superAdmin)
        ->get(route('admin.reports.sales', [
            'from' => '2026-12-01',
            'to' => '2026-12-03',
            'view' => 'cinemas',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/reports/sales')
            ->where('view', 'cinemas')
            ->has('cinemas_report', 2)
        );
})->group('T-RP-06', 'T-RP-07', 'T-RP-18');

it('rejects invalid date formats, reversed ranges, and ranges longer than 366 days', function (string $from, string $to, string $errorField): void {
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();

    $this->actingAs($superAdmin)
        ->from(route('admin.reports.sales'))
        ->get(route('admin.reports.sales', ['from' => $from, 'to' => $to]))
        ->assertSessionHasErrors($errorField);
})->with([
    'range over 366 days' => ['2025-01-01', '2026-01-03', 'to'],
    'from after to' => ['2026-12-10', '2026-12-05', 'to'],
    'invalid calendar date' => ['2026-02-30', '2026-03-01', 'from'],
    'non date text' => ['bukan-tanggal', '2026-12-01', 'from'],
])->group('T-RP-08', 'T-VL-15');

it('keeps HTTP query count constant and within budget for 3 and 300 bookings', function (): void {
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create();
    createEnabledSeat($studio);
    $film = Film::factory()->create();
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 2, 10, 0, 0, 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 2, 12, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    Booking::factory()->count(3)->for($showtime)->paid()->create([
        'seat_count' => 1,
        'unit_price' => 40000,
        'total_amount' => 40000,
        'paid_at' => CarbonImmutable::create(2026, 12, 2, 9, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $url = route('admin.reports.sales', ['from' => '2026-12-01', 'to' => '2026-12-03']);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($superAdmin)->get($url)->assertOk();
    $smallQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    $extra = [];
    for ($i = 0; $i < 297; $i++) {
        $customer = User::factory()->create();
        $extra[] = Booking::factory()->for($customer)->for($showtime)->paid()->make([
            'seat_count' => 1,
            'unit_price' => 40000,
            'total_amount' => 40000,
            'paid_at' => CarbonImmutable::create(2026, 12, 2, 9, 0, 0, 'Asia/Jakarta')->utc(),
            'is_pending' => null,
        ])->getAttributes();
    }
    foreach (array_chunk($extra, 100) as $chunk) {
        DB::table('bookings')->insert($chunk);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($superAdmin)->get($url)->assertOk();
    $largeQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($smallQueries)->toBeLessThanOrEqual(10)
        ->and($largeQueries)->toBeLessThanOrEqual(10)
        ->and($largeQueries)->toBe($smallQueries);
})->group('T-RP-11');

it('exports safe CSV with no-store headers, audit record, and formula neutralization', function (): void {
    $cinema = Cinema::factory()->create(['slug' => 'aeon-cikarang', 'name' => 'AEON Cikarang']);
    $studio = Studio::factory()->for($cinema)->create();
    createEnabledSeat($studio);
    $film = Film::factory()->create(['title' => '=HYPERLINK("https://evil.test")']);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 2, 10, 0, 0, 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 2, 12, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    $customer = User::factory()->create([
        'name' => 'Pelanggan Pribadi',
        'email' => 'pribadi@example.test',
    ]);
    Booking::factory()->for($customer)->for($showtime)->paid()->create([
        'seat_count' => 2,
        'unit_price' => 45000,
        'total_amount' => 90000,
        'paid_at' => CarbonImmutable::create(2026, 12, 2, 9, 0, 0, 'Asia/Jakarta')->utc(),
    ]);

    $cinemaAdmin = User::factory()->cinemaAdmin($cinema)->withTwoFactor()->create();

    $response = $this->actingAs($cinemaAdmin)
        ->get(route('admin.reports.sales.export', [
            'from' => '2026-12-01',
            'to' => '2026-12-03',
            'view' => 'showtimes',
        ]));

    $response->assertOk();

    $cacheControl = (string) $response->headers->get('Cache-Control');
    $disposition = (string) $response->headers->get('Content-Disposition');
    expect($cacheControl)->toContain('private')->toContain('no-store')
        ->and($disposition)->toContain('richie-cinema-laporan-aeon-cikarang-2026-12-01-2026-12-03.csv');

    $body = $response->streamedContent();
    expect(str_starts_with($body, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($body)->toContain("'=HYPERLINK(")
        ->and($body)->toContain('90000')
        ->and($body)->not->toContain('Pelanggan Pribadi')
        ->and($body)->not->toContain('pribadi@example.test');

    $audit = AuditLog::query()
        ->where('event', 'data.report_exported')
        ->where('actor_user_id', $cinemaAdmin->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Data)
        ->and($audit?->cinema_id)->toBe($cinema->id);
})->group('T-RP-13', 'T-RP-14', 'T-RP-17', 'T-RP-18');

it('rate limits CSV exports to 5 requests per minute per user', function (): void {
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $url = route('admin.reports.sales.export', [
        'from' => '2026-12-01',
        'to' => '2026-12-03',
        'view' => 'summary',
    ]);

    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($superAdmin)->get($url)->assertOk();
    }

    $this->actingAs($superAdmin)->get($url)->assertStatus(429);
})->group('T-RP-16');
