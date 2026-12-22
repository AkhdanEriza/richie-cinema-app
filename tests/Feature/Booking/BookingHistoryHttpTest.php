<?php

declare(strict_types=1);

use App\Actions\Booking\ListCustomerBookings;
use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array{0: Cinema, 1: Studio, 2: Film}
 */
function makeBookingHistoryCatalogFixture(): array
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
        'title' => 'Layar Malam Cikarang',
    ]);

    return [$cinema, $studio, $film];
}

function makeHistoryBookingForCustomer(
    User $customer,
    Cinema $cinema,
    Studio $studio,
    Film $film,
    BookingStatus $status,
    CarbonImmutable $createdAt,
    CarbonImmutable $startsAt,
    array $seats = ['A1', 'A2'],
): Booking {
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes(120),
        'price_per_seat' => 45000,
    ]);

    $factory = Booking::factory()
        ->for($customer)
        ->for($showtime)
        ->withSeats($seats);

    $factory = match ($status) {
        BookingStatus::Paid => $factory->paid($createdAt),
        BookingStatus::Expired => $factory->expired($createdAt),
        BookingStatus::Cancelled => $factory->cancelled($createdAt),
        BookingStatus::PendingPayment => $factory->pendingPayment(),
    };

    $booking = $factory->create([
        'cinema_id' => $cinema->id,
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);

    return $booking;
}

it('scopes bookings.index strictly to owner, orders newest first, paginates 10 per page, returns no-store header, and matches props contract without internal IDs', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-22 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, $studio, $film] = makeBookingHistoryCatalogFixture();
    $customerA = User::factory()->customer()->create();
    $customerB = User::factory()->customer()->create();

    $statuses = [
        BookingStatus::Paid,
        BookingStatus::PendingPayment,
        BookingStatus::Expired,
        BookingStatus::Cancelled,
    ];

    $createdUlids = [];
    for ($i = 1; $i <= 12; $i++) {
        $status = $statuses[($i - 1) % count($statuses)];
        $booking = makeHistoryBookingForCustomer(
            customer: $customerA,
            cinema: $cinema,
            studio: $studio,
            film: $film,
            status: $status,
            createdAt: $nowUtc->subMinutes(60 - $i),
            startsAt: $nowUtc->addHours(5 + ($i * 3)),
            seats: ['A1', 'A2'],
        );
        $createdUlids[] = $booking->ulid;
    }

    $otherUlids = [];
    for ($i = 1; $i <= 3; $i++) {
        $otherBooking = makeHistoryBookingForCustomer(
            customer: $customerB,
            cinema: $cinema,
            studio: $studio,
            film: $film,
            status: BookingStatus::Paid,
            createdAt: $nowUtc->subMinutes(10 - $i),
            startsAt: $nowUtc->addHours(50 + ($i * 3)),
            seats: ['B1'],
        );
        $otherUlids[] = $otherBooking->ulid;
    }

    $expectedNewestFirst = array_reverse($createdUlids);

    $response = $this->actingAs($customerA)
        ->get(route('bookings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/bookings/index')
            ->where('filters.status', null)
            ->where('bookings.meta.page', 1)
            ->where('bookings.meta.per_page', 10)
            ->where('bookings.meta.total', 12)
            ->where('bookings.meta.last_page', 2)
            ->has('bookings.data', 10)
            ->where('bookings.data.0.ulid', $expectedNewestFirst[0])
            ->where('bookings.data.9.ulid', $expectedNewestFirst[9])
            ->where('bookings.data', function ($rows) use ($otherUlids): bool {
                foreach ($rows as $row) {
                    if (in_array($row['ulid'], $otherUlids, true)) {
                        return false;
                    }
                }

                return true;
            })
            ->where('bookings.data.0.seats', ['A1', 'A2'])
            ->where('bookings.data.0.total_amount', 90000)
            ->where('bookings.data.0.showtime.film.title', 'Layar Malam Cikarang')
            ->where('bookings.data.0.showtime.cinema.name', 'AEON Mall Deltamas XXI')
            ->where('bookings.data.0.showtime.studio.name', 'Studio 1')
            ->has('bookings.data.0', fn (Assert $item) => $item
                ->hasAll([
                    'ulid',
                    'code',
                    'status',
                    'seat_count',
                    'unit_price',
                    'total_amount',
                    'expires_at',
                    'paid_at',
                    'cancelled_at',
                    'expired_at',
                    'seats',
                    'showtime',
                ])
                ->missing('id')
                ->missing('user_id')
                ->missing('cinema_id')
            )
            ->missing('bookings.data.0.id')
            ->missing('bookings.data.0.user_id')
            ->missing('bookings.data.0.cinema_id')
        );

    expect((string) $response->headers->get('Cache-Control'))
        ->toContain('private')
        ->toContain('no-store');

    $this->actingAs($customerA)
        ->get(route('bookings.index', ['page' => 2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/bookings/index')
            ->where('bookings.meta.page', 2)
            ->where('bookings.meta.total', 12)
            ->has('bookings.data', 2)
            ->where('bookings.data.0.ulid', $expectedNewestFirst[10])
            ->where('bookings.data.1.ulid', $expectedNewestFirst[11])
        );
})->group('T-TK-22', 'T-FE-15');

it('filters bookings.index by status and gracefully falls back on invalid filter or tampered query params', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-22 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, $studio, $film] = makeBookingHistoryCatalogFixture();
    $customer = User::factory()->customer()->create();
    $otherCustomer = User::factory()->customer()->create();

    foreach (BookingStatus::cases() as $index => $status) {
        makeHistoryBookingForCustomer(
            customer: $customer,
            cinema: $cinema,
            studio: $studio,
            film: $film,
            status: $status,
            createdAt: $nowUtc->subMinutes(20 - $index),
            startsAt: $nowUtc->addHours(5 + ($index * 3)),
        );
    }

    makeHistoryBookingForCustomer(
        customer: $otherCustomer,
        cinema: $cinema,
        studio: $studio,
        film: $film,
        status: BookingStatus::Paid,
        createdAt: $nowUtc->subMinutes(5),
        startsAt: $nowUtc->addHours(40),
    );

    foreach (BookingStatus::cases() as $status) {
        $this->actingAs($customer)
            ->get(route('bookings.index', ['status' => $status->value]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', $status->value)
                ->where('bookings.meta.total', 1)
                ->where('bookings.data.0.status', $status->value)
            );
    }

    $this->actingAs($customer)
        ->get(route('bookings.index', [
            'status' => 'invalid_status',
            'page' => -5,
            'user_id' => $otherCustomer->id,
            'role' => UserRole::SuperAdmin->value,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.status', null)
            ->where('bookings.meta.page', 1)
            ->where('bookings.meta.total', 4)
        );
})->group('T-TK-22', 'T-VL-07', 'T-VL-08');

it('executes a constant query count within the 6-query budget for 3 vs 30 bookings', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-22 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, $studio, $film] = makeBookingHistoryCatalogFixture();
    $customerSmall = User::factory()->customer()->create();
    $customerLarge = User::factory()->customer()->create();

    for ($i = 1; $i <= 3; $i++) {
        makeHistoryBookingForCustomer(
            customer: $customerSmall,
            cinema: $cinema,
            studio: $studio,
            film: $film,
            status: BookingStatus::Paid,
            createdAt: $nowUtc->subMinutes(100 - $i),
            startsAt: $nowUtc->addHours(5 + ($i * 3)),
            seats: ['A1', 'A2'],
        );
    }

    for ($i = 1; $i <= 30; $i++) {
        makeHistoryBookingForCustomer(
            customer: $customerLarge,
            cinema: $cinema,
            studio: $studio,
            film: $film,
            status: BookingStatus::Paid,
            createdAt: $nowUtc->subMinutes(100 - $i),
            startsAt: $nowUtc->addHours(5 + ($i * 3)),
            seats: ['A1', 'A2', 'A3'],
        );
    }

    $measure = function (User $user): int {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($user)->get(route('bookings.index'))->assertOk();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $queriesSmall = $measure($customerSmall);
    $queriesLarge = $measure($customerLarge);

    expect($queriesLarge)->toBe($queriesSmall)
        ->and($queriesLarge)->toBeLessThanOrEqual(6);
})->group('T-TK-22');

it('handles soft-deleted film and showtime without failing and sets is_bookable to false', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-22 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, $studio, $film] = makeBookingHistoryCatalogFixture();
    $customer = User::factory()->customer()->create();

    $booking = makeHistoryBookingForCustomer(
        customer: $customer,
        cinema: $cinema,
        studio: $studio,
        film: $film,
        status: BookingStatus::Paid,
        createdAt: $nowUtc->subHour(),
        startsAt: $nowUtc->addHours(10),
    );

    $booking->showtime->delete();
    $film->delete();

    $this->actingAs($customer)
        ->get(route('bookings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('bookings.data.0.ulid', $booking->ulid)
            ->where('bookings.data.0.showtime.film.title', 'Layar Malam Cikarang')
            ->where('bookings.data.0.showtime.is_bookable', false)
        );
})->group('T-TK-22');

it('matches BookingResource::format output exactly from ListCustomerBookings for active and soft-deleted relations', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-22 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    [$cinema, $studio, $film] = makeBookingHistoryCatalogFixture();
    $customer = User::factory()->customer()->create();

    $activeBooking = makeHistoryBookingForCustomer(
        customer: $customer,
        cinema: $cinema,
        studio: $studio,
        film: $film,
        status: BookingStatus::Paid,
        createdAt: $nowUtc->subMinutes(10),
        startsAt: $nowUtc->addHours(8),
        seats: ['A1', 'A2', 'B1'],
    );

    $deletedFilm = Film::factory()->nowShowing()->create([
        'title' => 'Film Arsip Lama',
    ]);
    $archivedBooking = makeHistoryBookingForCustomer(
        customer: $customer,
        cinema: $cinema,
        studio: $studio,
        film: $deletedFilm,
        status: BookingStatus::Expired,
        createdAt: $nowUtc->subMinutes(20),
        startsAt: $nowUtc->addHours(12),
        seats: ['B2'],
    );
    $archivedBooking->showtime->delete();
    $deletedFilm->delete();

    $result = app(ListCustomerBookings::class)->handle($customer, ['status' => null, 'page' => 1]);
    $itemsByUlid = collect($result['bookings']['data'])->keyBy('ulid');

    foreach ([$activeBooking, $archivedBooking] as $booking) {
        $loaded = Booking::query()
            ->whereKey($booking->id)
            ->with([
                'showtime' => static fn (BelongsTo $query) => $query->withTrashed(),
                'showtime.film' => static fn (BelongsTo $query) => $query->withTrashed(),
                'showtime.cinema',
                'showtime.studio',
                'bookingSeats.seat',
            ])
            ->firstOrFail();

        $expected = BookingResource::format($loaded, $nowUtc);
        expect($itemsByUlid->get($booking->ulid))->toEqual($expected);
    }
})->group('T-TK-22', 'T-FE-15');

it('allows unverified customer to view own bookings, redirects guests to login, and forbids staff roles', function (): void {
    $this->get(route('bookings.index'))
        ->assertRedirect(route('login'));

    $unverified = User::factory()->unverified()->create();
    $this->actingAs($unverified)
        ->get(route('bookings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/bookings/index')
            ->where('bookings.meta.total', 0)
        );

    $cinema = Cinema::factory()->create();
    $validator = User::factory()->validator($cinema)->create();
    $cinemaAdmin = User::factory()->cinemaAdmin($cinema)->withTwoFactor()->create();
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();

    foreach ([$validator, $cinemaAdmin, $superAdmin] as $staff) {
        $this->actingAs($staff)
            ->get(route('bookings.index'))
            ->assertForbidden();
    }
})->group('T-TK-22');
