<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingSeat;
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

it('scopes audit logs to own cinema and data category for cinema admin and shows all for super admin', function (): void {
    $cinemaA = Cinema::factory()->create(['slug' => 'cinema-a', 'name' => 'Bioskop A']);
    $cinemaB = Cinema::factory()->create(['slug' => 'cinema-b', 'name' => 'Bioskop B']);
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinemaAdminA = User::factory()->cinemaAdmin($cinemaA)->withTwoFactor()->create();

    AuditLog::query()->create([
        'occurred_at' => now(),
        'category' => AuditCategory::Data,
        'event' => 'data.showtime_created',
        'actor_user_id' => $cinemaAdminA->id,
        'actor_role' => UserRole::CinemaAdmin,
        'cinema_id' => $cinemaA->id,
        'ip_address' => '203.0.113.10',
        'metadata' => ['note' => '<script>alert(1)</script>'],
    ]);
    AuditLog::query()->create([
        'occurred_at' => now(),
        'category' => AuditCategory::Auth,
        'event' => 'auth.login_failed',
        'actor_user_id' => null,
        'cinema_id' => $cinemaA->id,
        'ip_address' => '203.0.113.20',
        'metadata' => ['layer' => 'pair'],
    ]);
    AuditLog::query()->create([
        'occurred_at' => now(),
        'category' => AuditCategory::Data,
        'event' => 'data.showtime_created',
        'actor_user_id' => $superAdmin->id,
        'actor_role' => UserRole::SuperAdmin,
        'cinema_id' => $cinemaB->id,
        'ip_address' => '203.0.113.30',
        'metadata' => ['note' => 'cinema b'],
    ]);

    // Cinema admin sees only own cinema data category logs and no IP address
    $this->actingAs($cinemaAdminA)
        ->get(route('admin.audit-logs.index', ['cinema' => $cinemaB->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/audit-logs/index')
            ->has('audit_logs.data', 1)
            ->where('audit_logs.data.0.category', 'data')
            ->where('audit_logs.data.0.cinema.slug', 'cinema-a')
            ->where('audit_logs.data.0.ip_address', null)
            ->where('categories', ['data'])
            ->has('cinemas', 0)
            ->missing('audit_logs.data.0.id')
            ->missing('audit_logs.data.0.actor_user_id')
            ->missing('audit_logs.data.0.cinema_id')
        );

    // Cinema admin requesting non-data category gets 403
    $this->actingAs($cinemaAdminA)
        ->get(route('admin.audit-logs.index', ['category' => 'auth']))
        ->assertForbidden();

    $this->actingAs($cinemaAdminA)
        ->get(route('admin.audit-logs.index', ['category' => 'security']))
        ->assertForbidden();

    // Super admin sees all logs (3 seeded + 2 security.access_denied from the forbidden checks above)
    $this->actingAs($superAdmin)
        ->get(route('admin.audit-logs.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/audit-logs/index')
            ->has('audit_logs.data', 5)
            ->where('categories', ['auth', 'data', 'security', 'payment'])
        );

    $this->actingAs($superAdmin)
        ->get(route('admin.audit-logs.index', ['category' => 'auth', 'event' => 'auth.login_failed']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/audit-logs/index')
            ->has('audit_logs.data', 1)
            ->where('audit_logs.data.0.ip_address', '203.0.113.20')
        );
})->group('T-AD-26', 'T-AD-17');

it('serves read-only system configuration without any secrets to super admin only', function (): void {
    $appKey = (string) config('app.key');
    config([
        'richie_cinema.payment.webhook_secret' => 'SECRET_WEBHOOK_TOKEN_NEVER_EXPOSE_12345',
        'richie_cinema.payment.webhook_secret_previous' => 'SECRET_PREV_WEBHOOK_NEVER_EXPOSE_12345',
        'richie_cinema.ticket.token_key' => 'SECRET_TICKET_HMAC_KEY_NEVER_EXPOSE_123',
        'richie_cinema.demo.account_password' => 'SECRET_DEMO_PASSWORD_NEVER_EXPOSE_12345',
        'richie_cinema.payment.simulation' => true,
        'richie_cinema.demo.mode' => true,
    ]);

    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinemaAdmin = User::factory()->cinemaAdmin()->withTwoFactor()->create();

    $this->actingAs($cinemaAdmin)->get(route('admin.config.show'))->assertForbidden();
    $this->actingAs($superAdmin)->post(route('admin.config.show'))->assertStatus(405);
    $this->actingAs($superAdmin)->put(route('admin.config.show'))->assertStatus(405);

    $response = $this->actingAs($superAdmin)
        ->get(route('admin.config.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/config/show')
            ->has('groups', 4)
        );

    $content = (string) $response->getContent();
    expect($content)->not->toContain($appKey)
        ->not->toContain('SECRET_WEBHOOK_TOKEN_NEVER_EXPOSE_12345')
        ->not->toContain('SECRET_PREV_WEBHOOK_NEVER_EXPOSE_12345')
        ->not->toContain('SECRET_TICKET_HMAC_KEY_NEVER_EXPOSE_123')
        ->not->toContain('SECRET_DEMO_PASSWORD_NEVER_EXPOSE_12345');
})->group('T-AD-27', 'T-AD-18');

it('keeps audit log index query count constant and ignores invalid sort and per_page', function (): void {
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();

    for ($i = 0; $i < 3; $i++) {
        AuditLog::query()->create([
            'occurred_at' => now()->subMinutes($i),
            'category' => AuditCategory::Data,
            'event' => 'data.film_created',
            'actor_user_id' => $superAdmin->id,
            'actor_role' => UserRole::SuperAdmin,
        ]);
    }

    $this->actingAs($superAdmin)
        ->get(route('admin.audit-logs.index', ['sort' => 'id', 'per_page' => 999]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', 'occurred_at')
            ->where('filters.per_page', 20)
        );

    $measure = function () use ($superAdmin): int {
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $this->actingAs($superAdmin)->get(route('admin.audit-logs.index'))->assertOk();

        return $queries;
    };

    $small = $measure();

    for ($i = 0; $i < 10; $i++) {
        AuditLog::query()->create([
            'occurred_at' => now()->subHours($i),
            'category' => AuditCategory::Data,
            'event' => 'data.showtime_updated',
            'actor_user_id' => $superAdmin->id,
            'actor_role' => UserRole::SuperAdmin,
        ]);
    }

    expect($measure())->toBe($small);
})->group('T-AD-29');

it('renders dashboard within 10 queries with scoped 24h occupancy, today WIB sales, and super admin alerts', function (): void {
    $nowWib = CarbonImmutable::create(2026, 12, 20, 14, 0, 0, 'Asia/Jakarta');
    $this->travelTo($nowWib->utc());

    $cinemaA = Cinema::factory()->create(['name' => 'Bioskop A']);
    $cinemaB = Cinema::factory()->create(['name' => 'Bioskop B']);
    $studioA = Studio::factory()->for($cinemaA)->regular()->create();
    $studioB = Studio::factory()->for($cinemaB)->regular()->create();
    $film = Film::factory()->create(['title' => 'Fajar Cikarang']);

    // Create 4 enabled seats in Studio A
    $seatsA = [];
    for ($i = 1; $i <= 4; $i++) {
        $seat = new Seat;
        $seat->forceFill([
            'studio_id' => $studioA->id,
            'row_label' => 'A',
            'number' => $i,
            'grid_row' => 1,
            'grid_col' => $i,
            'is_enabled' => true,
        ])->save();
        $seatsA[] = $seat;
    }

    $showtimeA = Showtime::factory()->for($cinemaA)->for($studioA)->for($film)->create([
        'starts_at' => $nowWib->addHours(3)->utc(),
        'ends_at' => $nowWib->addHours(5)->utc(),
        'price_per_seat' => 50000,
    ]);
    $showtimeB = Showtime::factory()->for($cinemaB)->for($studioB)->for($film)->create([
        'starts_at' => $nowWib->addHours(4)->utc(),
        'ends_at' => $nowWib->addHours(6)->utc(),
        'price_per_seat' => 60000,
    ]);

    // Showtime beyond 24h must not appear
    Showtime::factory()->for($cinemaA)->for($studioA)->for($film)->create([
        'starts_at' => $nowWib->addHours(30)->utc(),
        'ends_at' => $nowWib->addHours(32)->utc(),
    ]);

    $customer = User::factory()->create();
    $paidBookingA = Booking::factory()->for($customer)->for($showtimeA)->paid()->create([
        'seat_count' => 2,
        'unit_price' => 50000,
        'total_amount' => 100000,
        'paid_at' => $nowWib->subHour()->utc(),
    ]);

    for ($i = 0; $i < 2; $i++) {
        $claim = new BookingSeat;
        $claim->forceFill([
            'booking_id' => $paidBookingA->id,
            'showtime_id' => $showtimeA->id,
            'studio_id' => $studioA->id,
            'seat_id' => $seatsA[$i]->id,
            'is_active' => 1,
            'expires_at' => null,
            'released_at' => null,
        ])->save();
    }

    Booking::factory()->for($customer)->for($showtimeA)->pendingPayment()->create([
        'expires_at' => $nowWib->addMinutes(8)->utc(),
    ]);
    $otherCustomer = User::factory()->create();
    // Expired pending_payment booking (expires_at already passed) must not be counted as active pending
    Booking::factory()->for($otherCustomer)->for($showtimeA)->pendingPayment()->create([
        'expires_at' => $nowWib->subMinutes(2)->utc(),
    ]);
    Booking::factory()->for($customer)->for($showtimeB)->paid()->create([
        'seat_count' => 1,
        'unit_price' => 60000,
        'total_amount' => 60000,
        'paid_at' => $nowWib->subHour()->utc(),
    ]);
    // Yesterday WIB booking (should not count in today's WIB sales)
    Booking::factory()->for($customer)->for($showtimeA)->paid()->create([
        'seat_count' => 1,
        'unit_price' => 50000,
        'total_amount' => 50000,
        'paid_at' => $nowWib->startOfDay()->subMinute()->utc(),
    ]);

    AuditLog::query()->create([
        'occurred_at' => $nowWib->subDays(2)->utc(),
        'category' => AuditCategory::Payment,
        'event' => 'payment.late_success_anomaly',
    ]);
    AuditLog::query()->create([
        'occurred_at' => $nowWib->subHours(2)->utc(),
        'category' => AuditCategory::Auth,
        'event' => 'auth.login_failed',
    ]);

    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinemaAdminA = User::factory()->cinemaAdmin($cinemaA)->withTwoFactor()->create();

    $activeQueryCounter = null;
    DB::listen(static function () use (&$activeQueryCounter): void {
        if ($activeQueryCounter !== null) {
            $activeQueryCounter++;
        }
    });

    $measureDashboard = function (User $user, ?Closure $assert = null) use (&$activeQueryCounter): int {
        $activeQueryCounter = 0;
        $response = $this->actingAs($user)->get(route('admin.dashboard'))->assertOk();
        $count = $activeQueryCounter;
        $activeQueryCounter = null;

        if ($assert !== null) {
            $assert($response);
        }

        return $count;
    };

    $queriesSmall = $measureDashboard($superAdmin, function ($response): void {
        $response->assertInertia(fn (Assert $page) => $page
            ->component('admin/dashboard')
            ->has('upcoming_showtimes', 2)
            ->where('upcoming_showtimes.0.occupied_seats', 2)
            ->where('upcoming_showtimes.0.total_seats', 4)
            ->where('upcoming_showtimes.0.occupancy_percent', 50)
            ->where('pending_bookings_count', 1)
            ->where('today_sales.revenue', 160000)
            ->where('today_sales.tickets_sold', 3)
            ->where('today_sales.paid_bookings', 2)
            ->where('alerts.late_success_anomalies_7d', 1)
            ->where('alerts.failed_logins_24h', 1)
        );
    });

    expect($queriesSmall)->toBeLessThanOrEqual(10);

    // Cinema Admin sees only own cinema and no alerts panel
    $this->actingAs($cinemaAdminA)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dashboard')
            ->has('upcoming_showtimes', 1)
            ->where('upcoming_showtimes.0.cinema_name', 'Bioskop A')
            ->where('today_sales.revenue', 100000)
            ->where('today_sales.tickets_sold', 2)
            ->where('alerts', null)
        );

    // Query count stays constant and within budget as showtimes & bookings grow
    for ($i = 0; $i < 4; $i++) {
        $extraShowtime = Showtime::factory()->for($cinemaA)->for($studioA)->for($film)->create([
            'starts_at' => $nowWib->addHours(6 + $i)->utc(),
            'ends_at' => $nowWib->addHours(8 + $i)->utc(),
            'price_per_seat' => 50000,
        ]);
        Booking::factory()->for($customer)->for($extraShowtime)->paid()->create([
            'seat_count' => 1,
            'unit_price' => 50000,
            'total_amount' => 50000,
            'paid_at' => $nowWib->subMinutes(10)->utc(),
        ]);
    }

    $queriesLarge = $measureDashboard($superAdmin);
    expect($queriesLarge)->toBeLessThanOrEqual(10)
        ->and($queriesLarge)->toBe($queriesSmall);
})->group('T-AD-30', 'T-AD-17');
