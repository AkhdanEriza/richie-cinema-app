<?php

declare(strict_types=1);

use App\Actions\Admin\ListAdminBookings;
use App\Actions\Admin\ViewAdminBooking;
use App\Authorization\CinemaScope;
use App\Enums\AuditCategory;
use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Http\Resources\Admin\AdminBookingResource;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\PaymentAttempt;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

it('masks customer names consistently for cinema admin display', function (string $input, string $expected): void {
    expect(AdminBookingResource::maskName($input))->toBe($expected);
})->with([
    'two words' => ['Akhdan Eriza', 'A*** E***'],
    'single word' => ['Budi', 'B***'],
    'single character' => ['A', 'A***'],
    'extra whitespace' => ['  Siti   Nur  Rahma  ', 'S*** N*** R***'],
    'empty string' => ['   ', '***'],
    'unicode initial' => ['Élodie Pratama', 'É*** P***'],
])->group('T-AD-19');

it('lists bookings within cinema scope with code, status, showtime, WIB date filters and soft-deleted relations', function (): void {
    $nowWib = CarbonImmutable::create(2026, 12, 20, 15, 0, 0, 'Asia/Jakarta');
    $this->travelTo($nowWib->utc());

    $cinemaA = Cinema::factory()->create(['slug' => 'cinema-a', 'name' => 'Bioskop A']);
    $cinemaB = Cinema::factory()->create(['slug' => 'cinema-b', 'name' => 'Bioskop B']);
    $studioA = Studio::factory()->for($cinemaA)->regular()->create(['name' => 'Studio 1']);
    $studioB = Studio::factory()->for($cinemaB)->regular()->create(['name' => 'Studio 2']);
    $film = Film::factory()->create(['title' => 'Senja Cikarang']);

    $showtimeA = Showtime::factory()->for($cinemaA)->for($studioA)->for($film)->create([
        'starts_at' => $nowWib->addHours(3)->utc(),
        'ends_at' => $nowWib->addHours(5)->utc(),
    ]);
    $showtimeB = Showtime::factory()->for($cinemaB)->for($studioB)->for($film)->create([
        'starts_at' => $nowWib->addHours(4)->utc(),
        'ends_at' => $nowWib->addHours(6)->utc(),
    ]);

    $customer = User::factory()->create([
        'name' => 'Andi Saputra',
        'email' => 'andi.saputra@example.com',
    ]);

    $bookingA = Booking::factory()->for($customer)->for($showtimeA)->paid($nowWib->utc())->withSeats(['A1', 'A2'])->create([
        'code' => 'ABCD2345',
        'created_at' => $nowWib->startOfDay()->addMinutes(30)->utc(),
    ]);
    Booking::factory()->for($customer)->for($showtimeA)->pendingPayment()->withSeats(['B1'])->create([
        'code' => 'WXYZ6789',
        'created_at' => $nowWib->subDay()->startOfDay()->addHours(12)->utc(),
    ]);
    Booking::factory()->for($customer)->for($showtimeB)->paid($nowWib->utc())->withSeats(['C1'])->create([
        'code' => 'EFGH9999',
        'created_at' => $nowWib->utc(),
    ]);

    // Soft-delete showtime and film to confirm admin listing still renders historical bookings
    $showtimeA->delete();
    $film->delete();

    $action = app(ListAdminBookings::class);
    $baseParams = [
        'q' => null,
        'status' => null,
        'showtime' => null,
        'cinema' => null,
        'from' => null,
        'to' => null,
        'page' => 1,
        'per_page' => 20,
        'sort' => 'created_at',
        'direction' => 'desc',
    ];

    $cinemaResult = $action->handle(CinemaScope::cinema($cinemaA->id), [
        ...$baseParams,
        'cinema' => $cinemaB->slug,
    ]);

    expect($cinemaResult['bookings']['meta']['total'])->toBe(2)
        ->and($cinemaResult['cinemas'])->toBe([])
        ->and($cinemaResult['filters']['cinema'])->toBeNull()
        ->and($cinemaResult['bookings']['data'][0]['customer'])->toBe([
            'ulid' => null,
            'name' => 'A*** S***',
            'email' => null,
        ])
        ->and($cinemaResult['bookings']['data'][0]['showtime']['is_deleted'])->toBeTrue()
        ->and($cinemaResult['bookings']['data'][0]['showtime']['film']['is_deleted'])->toBeTrue()
        ->and($cinemaResult['bookings']['data'][0]['seats'])->toBe(['A1', 'A2']);

    $codeResult = $action->handle(CinemaScope::all(), [
        ...$baseParams,
        'q' => 'abcd 2345',
    ]);
    expect($codeResult['bookings']['meta']['total'])->toBe(1)
        ->and($codeResult['bookings']['data'][0]['ulid'])->toBe($bookingA->ulid);

    // LIKE wildcards must be escaped and match nothing literally
    $wildcardResult = $action->handle(CinemaScope::all(), [
        ...$baseParams,
        'q' => '%%%%',
    ]);
    expect($wildcardResult['bookings']['meta']['total'])->toBe(0);

    $dateAndStatusResult = $action->handle(CinemaScope::all(), [
        ...$baseParams,
        'status' => BookingStatus::Paid->value,
        'from' => '2026-12-20',
        'to' => '2026-12-20',
        'showtime' => $showtimeA->ulid,
    ]);
    expect($dateAndStatusResult['bookings']['meta']['total'])->toBe(1)
        ->and($dateAndStatusResult['bookings']['data'][0]['code'])->toBe('ABCD2345')
        ->and($dateAndStatusResult['bookings']['data'][0]['customer']['email'])->toBe('andi.saputra@example.com');
})->group('T-AD-17', 'T-AD-19', 'T-AD-29');

it('builds masked or full booking details without QR/tokens and audits super admin customer views', function (): void {
    $now = CarbonImmutable::create(2026, 12, 20, 8, 0, 0, 'UTC');
    $this->travelTo($now);

    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->create();
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $now->addHours(2),
        'ends_at' => $now->addHours(4),
    ]);

    $customer = User::factory()->create([
        'name' => 'Rani Wijaya',
        'email' => 'rani.wijaya@example.com',
    ]);

    $booking = Booking::factory()->for($customer)->for($showtime)->paid($now->subMinutes(5))->withSeats(['A2', 'A1'])->create([
        'created_at' => $now->subMinutes(10),
    ]);

    $payment = new PaymentAttempt;
    $payment->forceFill([
        'booking_id' => $booking->id,
        'idempotency_key' => 'idem-secret-key-should-not-expose',
        'method' => PaymentMethod::Qris,
        'status' => PaymentStatus::Succeeded,
        'amount' => $booking->total_amount,
        'is_active' => null,
        'expires_at' => $now->addMinutes(5),
        'completed_at' => $now->subMinutes(5),
        'gateway_reference' => 'gw-secret-ref-should-not-expose',
        'failure_reason' => 'internal-reason-should-not-expose',
    ])->save();

    $bookingSeats = $booking->bookingSeats()->with('seat')->get()->sortBy(fn ($bs) => $bs->seat->number)->values();
    Ticket::factory()->used($now->subMinutes(2))->create([
        'booking_seat_id' => $bookingSeats[0]->id,
        'code' => 'TKTCODE234',
    ]);
    Ticket::factory()->valid()->create([
        'booking_seat_id' => $bookingSeats[1]->id,
        'code' => 'TKTCODE567',
    ]);

    $action = app(ViewAdminBooking::class);
    $cinemaAdmin = User::factory()->cinemaAdmin($cinema)->withTwoFactor()->create();
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $request = Request::create('/admin/bookings/'.$booking->ulid, 'GET');

    $adminResult = $action->handle($cinemaAdmin, CinemaScope::cinema($cinema->id), $booking, $request);

    expect($adminResult['can_view_customer'])->toBeFalse()
        ->and($adminResult['booking']['customer'])->toBe([
            'ulid' => null,
            'name' => 'R*** W***',
            'email' => null,
        ])
        ->and($adminResult['booking']['tickets_summary'])->toBe([
            'total' => 2,
            'valid' => 1,
            'used' => 1,
        ])
        ->and(array_keys($adminResult['booking']['tickets'][0]))->toBe(['ulid', 'seat_label', 'status', 'used_at'])
        ->and(array_keys($adminResult['booking']['payment_attempts'][0]))->toBe(['ulid', 'status', 'method', 'amount', 'created_at', 'completed_at', 'expires_at'])
        ->and(AuditLog::query()->where('event', 'data.customer_viewed')->count())->toBe(0);

    $superResult = $action->handle($superAdmin, CinemaScope::all(), $booking, $request);

    expect($superResult['can_view_customer'])->toBeTrue()
        ->and($superResult['booking']['customer'])->toBe([
            'ulid' => $customer->ulid,
            'name' => 'Rani Wijaya',
            'email' => 'rani.wijaya@example.com',
        ]);

    $audit = AuditLog::query()->where('event', 'data.customer_viewed')->first();
    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Data)
        ->and($audit?->actor_user_id)->toBe($superAdmin->id)
        ->and($audit?->subject_type)->toBe(User::class)
        ->and($audit?->subject_id)->toBe($customer->id)
        ->and($audit?->cinema_id)->toBeNull()
        ->and($audit?->metadata)->toEqual([
            'target_ulid' => $customer->ulid,
            'booking_ulid' => $booking->ulid,
            'source' => 'admin.bookings.show',
        ]);
})->group('T-AD-19', 'T-AD-20');
