<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\PaymentAttempt;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Cache::flush();
});

it('masks customer name and omits email and QR data when cinema admin views bookings', function (): void {
    $cinemaA = Cinema::factory()->create(['slug' => 'cinema-a', 'name' => 'Bioskop A']);
    $cinemaB = Cinema::factory()->create(['slug' => 'cinema-b', 'name' => 'Bioskop B']);
    $studioA = Studio::factory()->for($cinemaA)->regular()->create();
    $studioB = Studio::factory()->for($cinemaB)->regular()->create();
    $film = Film::factory()->create(['title' => 'Langit Cikarang']);

    $showtimeA = Showtime::factory()->for($cinemaA)->for($studioA)->for($film)->create();
    $showtimeB = Showtime::factory()->for($cinemaB)->for($studioB)->for($film)->create();

    $customer = User::factory()->create([
        'name' => 'Ahmad Santoso',
        'email' => 'ahmad.rahasia@example.com',
    ]);

    $bookingA = Booking::factory()->for($customer)->for($showtimeA)->paid()->withSeats(['A1', 'A2'])->create([
        'code' => 'ABCD2345',
    ]);
    $bookingB = Booking::factory()->for($customer)->for($showtimeB)->paid()->withSeats(['B1'])->create([
        'code' => 'WXYZ6789',
    ]);

    $idempotencyCanary = 'idem-booking-'.str_repeat('a', 12);

    $payment = new PaymentAttempt;
    $payment->forceFill([
        'booking_id' => $bookingA->id,
        'idempotency_key' => $idempotencyCanary,
        'method' => PaymentMethod::Ewallet,
        'status' => PaymentStatus::Failed,
        'amount' => $bookingA->total_amount,
        'is_active' => null,
        'expires_at' => now()->addMinutes(5),
        'completed_at' => now(),
        'gateway_reference' => 'gw-ref-never-leak',
    ])->save();

    $seat = $bookingA->bookingSeats()->firstOrFail();
    Ticket::factory()->valid()->create([
        'booking_seat_id' => $seat->id,
        'code' => 'TKTSECRETX',
    ]);

    $cinemaAdminA = User::factory()->cinemaAdmin($cinemaA)->withTwoFactor()->create();

    $indexResponse = $this->actingAs($cinemaAdminA)
        ->get(route('admin.bookings.index', ['cinema' => $cinemaB->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/bookings/index')
            ->has('bookings.data', 1)
            ->where('bookings.data.0.ulid', $bookingA->ulid)
            ->where('bookings.data.0.customer.name', 'A*** S***')
            ->where('bookings.data.0.customer.email', null)
            ->where('bookings.data.0.customer.ulid', null)
            ->has('cinemas', 0)
            ->missing('bookings.data.0.id')
            ->missing('bookings.data.0.user_id')
            ->missing('bookings.data.0.cinema_id')
            ->missing('bookings.data.0.showtime_id')
        );

    expect((string) $indexResponse->getContent())
        ->not->toContain('Ahmad Santoso')
        ->not->toContain('ahmad.rahasia@example.com');

    $showResponse = $this->actingAs($cinemaAdminA)
        ->get(route('admin.bookings.show', ['booking' => $bookingA->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/bookings/show')
            ->where('can_view_customer', false)
            ->where('booking.ulid', $bookingA->ulid)
            ->where('booking.customer.name', 'A*** S***')
            ->where('booking.customer.email', null)
            ->where('booking.seats', ['A1', 'A2'])
            ->has('booking.timeline', 2)
            ->has('booking.payment_attempts', 1)
            ->where('booking.payment_attempts.0.status', PaymentStatus::Failed->value)
            ->missing('booking.payment_attempts.0.idempotency_key')
            ->missing('booking.payment_attempts.0.gateway_reference')
            ->where('booking.tickets_summary.total', 1)
            ->where('booking.tickets_summary.valid', 1)
            ->where('booking.tickets_summary.used', 0)
            ->missing('booking.tickets.0.code')
            ->missing('booking.tickets.0.token_hash')
        );

    expect((string) $showResponse->getContent())
        ->not->toContain('Ahmad Santoso')
        ->not->toContain('ahmad.rahasia@example.com')
        ->not->toContain($idempotencyCanary)
        ->not->toContain('gw-ref-never-leak')
        ->not->toContain('TKTSECRETX')
        ->not->toContain('qr.svg');

    // Out-of-scope booking returns 404
    $this->actingAs($cinemaAdminA)
        ->get(route('admin.bookings.show', ['booking' => $bookingB->ulid]))
        ->assertNotFound();

    // Invalid ULID returns 404
    $this->actingAs($cinemaAdminA)
        ->get(route('admin.bookings.show', ['booking' => 'not-a-ulid']))
        ->assertNotFound();

    expect(AuditLog::query()->where('event', 'data.customer_viewed')->count())->toBe(0);
})->group('T-AD-19', 'T-AD-17', 'T-AZ-20');

it('shows customer name and email to super admin and logs data.customer_viewed without leaking PII to audit logs', function (): void {
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->create();
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create();
    $customer = User::factory()->create([
        'name' => 'Dewi Lestari',
        'email' => 'dewi.lestari@example.com',
    ]);
    $booking = Booking::factory()->for($customer)->for($showtime)->paid()->withSeats(['A3'])->create();

    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinemaAdmin = User::factory()->cinemaAdmin($cinema)->withTwoFactor()->create();

    $this->actingAs($superAdmin)
        ->get(route('admin.bookings.show', ['booking' => $booking->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/bookings/show')
            ->where('can_view_customer', true)
            ->where('booking.customer.ulid', $customer->ulid)
            ->where('booking.customer.name', 'Dewi Lestari')
            ->where('booking.customer.email', 'dewi.lestari@example.com')
        );

    $audit = AuditLog::query()
        ->where('event', 'data.customer_viewed')
        ->where('actor_user_id', $superAdmin->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Data)
        ->and($audit?->cinema_id)->toBeNull()
        ->and(json_encode($audit?->metadata))->not->toContain('Dewi Lestari')
        ->not->toContain('dewi.lestari@example.com');

    // Cinema admin must not see the super admin's customer_viewed audit entry
    $this->actingAs($cinemaAdmin)
        ->get(route('admin.audit-logs.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('audit_logs.data', 0)
        );
})->group('T-AD-20');

it('keeps booking index query count constant, ignores invalid sort/per_page, and rejects write verbs', function (): void {
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->create();
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create();
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();

    for ($i = 1; $i <= 3; $i++) {
        $customer = User::factory()->create();
        Booking::factory()->for($customer)->for($showtime)->paid()->withSeats(['A'.$i])->create();
    }

    $this->actingAs($superAdmin)
        ->get(route('admin.bookings.index', ['sort' => 'user_id', 'per_page' => 999]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', 'created_at')
            ->where('filters.per_page', 20)
        );

    $firstBooking = Booking::query()->firstOrFail();
    $this->actingAs($superAdmin)->post(route('admin.bookings.index'))->assertStatus(405);
    $this->actingAs($superAdmin)->put(route('admin.bookings.show', ['booking' => $firstBooking->ulid]))->assertStatus(405);
    $this->actingAs($superAdmin)->delete(route('admin.bookings.show', ['booking' => $firstBooking->ulid]))->assertStatus(405);

    $measure = function () use ($superAdmin): int {
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $this->actingAs($superAdmin)->get(route('admin.bookings.index'))->assertOk();

        return $queries;
    };

    $small = $measure();

    for ($i = 4; $i <= 15; $i++) {
        $customer = User::factory()->create();
        Booking::factory()->for($customer)->for($showtime)->paid()->withSeats(['B'.$i])->create();
    }

    expect($measure())->toBe($small);
})->group('T-AD-29');
