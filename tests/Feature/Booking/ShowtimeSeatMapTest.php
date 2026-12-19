<?php

declare(strict_types=1);

use App\Enums\BookingStatus;
use App\Enums\SeatState;
use App\Enums\StudioType;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Support\RateLimitCatalog;
use Carbon\CarbonImmutable;
use Database\Factories\StudioFactory;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Cache::flush();
});

/**
 * @param  array<mixed>  $data
 * @param  list<string>  $forbiddenKeys
 * @return list<string>
 */
function findSeatMapForbiddenKeys(array $data, array $forbiddenKeys, string $prefix = ''): array
{
    $found = [];

    foreach ($data as $key => $value) {
        $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";

        if (is_string($key) && in_array($key, $forbiddenKeys, true)) {
            $found[] = $path;
        }

        if (is_array($value)) {
            $found = [...$found, ...findSeatMapForbiddenKeys($value, $forbiddenKeys, $path)];
        }
    }

    return $found;
}

function makeSeatMapStudioWithFiveSeats(): array
{
    $cinema = Cinema::factory()->create(['slug' => 'aeon-deltamas-xxi', 'name' => 'AEON Mall Deltamas XXI', 'city' => 'Cikarang']);
    $studio = Studio::factory()->for($cinema)->create([
        'name' => 'Studio 1',
        'type' => StudioType::Regular,
        'grid_rows' => 2,
        'grid_cols' => 4,
    ]);

    $seats = [];
    $coords = [
        ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => true],
        ['row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 2, 'is_enabled' => true],
        ['row_label' => 'A', 'number' => 3, 'grid_row' => 1, 'grid_col' => 4, 'is_enabled' => true],
        ['row_label' => 'B', 'number' => 1, 'grid_row' => 2, 'grid_col' => 1, 'is_enabled' => false],
        ['row_label' => 'B', 'number' => 2, 'grid_row' => 2, 'grid_col' => 2, 'is_enabled' => true],
    ];

    foreach ($coords as $coord) {
        $seat = new Seat([
            'studio_id' => $studio->id,
            'row_label' => $coord['row_label'],
            'number' => $coord['number'],
            'grid_row' => $coord['grid_row'],
            'grid_col' => $coord['grid_col'],
        ]);
        $seat->is_enabled = $coord['is_enabled'];
        $seat->save();
        $seats[$coord['row_label'].$coord['number']] = $seat;
    }

    $film = Film::factory()->nowShowing()->create(['slug' => 'langit-senja-cikarang']);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-20 15:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-20 17:00:00', 'Asia/Jakarta')->utc(),
        'price_per_seat' => 45000,
    ]);

    return [$cinema, $studio, $film, $showtime, $seats];
}

it('renders seat map for guests without exposing internal ids or user data', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));

    [$cinema, $studio, $film, $showtime] = makeSeatMapStudioWithFiveSeats();
    $otherUser = User::factory()->create();

    $otherBooking = Booking::factory()->for($otherUser)->for($showtime)->pendingPayment()->withSeats(['A2'])->create([
        'cinema_id' => $cinema->id,
    ]);

    $response = $this->get(route('showtimes.show', ['showtime' => $showtime->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/showtimes/show')
            ->hasAll([
                'showtime',
                'studio',
                'seats',
                'max_seats',
                'price_per_seat',
                'is_bookable',
                'seat_hold_minutes',
                'booking_close_minutes_before',
                'poll_interval_seconds',
                'pending_booking',
                'server_now',
            ])
            ->where('showtime.ulid', $showtime->ulid)
            ->where('showtime.film.slug', $film->slug)
            ->where('showtime.cinema.slug', $cinema->slug)
            ->where('studio.grid_rows', $studio->grid_rows)
            ->where('studio.grid_cols', $studio->grid_cols)
            ->where('studio.row_labels', ['A', 'B'])
            ->where('price_per_seat', 45000)
            ->where('is_bookable', true)
            ->where('pending_booking', null)
            ->where('max_seats', (int) config('richie_cinema.max_seats_per_booking'))
            ->where('seat_hold_minutes', (int) config('richie_cinema.seat_hold_minutes'))
            ->where('booking_close_minutes_before', (int) config('richie_cinema.booking_close_minutes_before'))
            ->where('poll_interval_seconds', (int) config('richie_cinema.seat_poll_interval_seconds'))
            ->has('seats', 5)
            ->has('seats.0', fn (Assert $seat) => $seat
                ->hasAll(['label', 'row', 'col', 'state'])
                ->where('label', 'A1')
                ->where('row', 1)
                ->where('col', 1)
                ->where('state', SeatState::Available->value)
            )
            ->where('seats.1.state', SeatState::Held->value)
        );

    /** @var array{props?: array<string, mixed>} $pageData */
    $pageData = $response->viewData('page');
    $props = $pageData['props'] ?? [];

    $forbiddenKeys = [
        'id',
        'seat_id',
        'studio_id',
        'cinema_id',
        'film_id',
        'showtime_id',
        'booking_id',
        'user_id',
        'email',
        'password',
        'expires_at',
        'created_at',
        'updated_at',
        'deleted_at',
        'is_enabled',
    ];

    expect(findSeatMapForbiddenKeys($props, $forbiddenKeys))->toBeEmpty()
        ->and(json_encode($props))->not->toContain($otherBooking->ulid)
        ->and(json_encode($props))->not->toContain($otherUser->email);
})->group('T-ST-01', 'T-FE-15');

it('maps available, held, sold, unavailable, and mine seat states accurately', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));

    [$cinema, , , $showtime] = makeSeatMapStudioWithFiveSeats();
    $viewer = User::factory()->create();
    $otherUser = User::factory()->create();

    $viewerBooking = Booking::factory()->for($viewer)->for($showtime)->pendingPayment()->withSeats(['B2'])->create([
        'cinema_id' => $cinema->id,
    ]);
    $otherPendingBooking = Booking::factory()->for($otherUser)->for($showtime)->pendingPayment()->withSeats(['A2'])->create([
        'cinema_id' => $cinema->id,
    ]);
    Booking::factory()->for($otherUser)->for($showtime)->paid()->withSeats(['A3'])->create([
        'cinema_id' => $cinema->id,
    ]);

    $this->actingAs($viewer)
        ->get(route('showtimes.show', ['showtime' => $showtime->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pending_booking.ulid', $viewerBooking->ulid)
            ->where('seats', function ($seats): bool {
                $byLabel = collect($seats)->keyBy('label');

                return $byLabel['A1']['state'] === SeatState::Available->value
                    && $byLabel['A2']['state'] === SeatState::Held->value
                    && $byLabel['A3']['state'] === SeatState::Sold->value
                    && $byLabel['B1']['state'] === SeatState::Unavailable->value
                    && $byLabel['B2']['state'] === SeatState::Mine->value;
            })
        );

    $this->actingAs($otherUser)
        ->get(route('showtimes.show', ['showtime' => $showtime->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pending_booking.ulid', $otherPendingBooking->ulid)
            ->where('seats', function ($seats): bool {
                $byLabel = collect($seats)->keyBy('label');

                return $byLabel['A2']['state'] === SeatState::Mine->value
                    && $byLabel['B2']['state'] === SeatState::Held->value;
            })
        );
})->group('T-ST-02');

it('treats expired unswept claims as available without mutating the database on GET', function (): void {
    $nowWib = CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Jakarta');
    $this->travelTo($nowWib);

    [$cinema, , , $showtime] = makeSeatMapStudioWithFiveSeats();
    $viewer = User::factory()->create();

    $staleBooking = Booking::factory()->for($viewer)->for($showtime)->pendingPayment()->withSeats(['A2'])->create([
        'cinema_id' => $cinema->id,
        'expires_at' => $nowWib->subMinute()->utc(),
    ]);
    BookingSeat::query()
        ->where('booking_id', $staleBooking->id)
        ->update(['expires_at' => $nowWib->subMinute()->utc()]);

    $this->actingAs($viewer)
        ->get(route('showtimes.show', ['showtime' => $showtime->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pending_booking', null)
            ->where('seats', function ($seats): bool {
                $byLabel = collect($seats)->keyBy('label');

                return $byLabel['A2']['state'] === SeatState::Available->value;
            })
        );

    $staleBooking->refresh();
    $claim = BookingSeat::query()->where('booking_id', $staleBooking->id)->firstOrFail();

    expect($staleBooking->status)->toBe(BookingStatus::PendingPayment)
        ->and($claim->is_active)->toBe(1);
})->group('T-ST-03');

it('returns fresh seat states on Inertia partial reload without caching', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));

    [$cinema, , , $showtime] = makeSeatMapStudioWithFiveSeats();
    $otherUser = User::factory()->create();

    $response = $this->get(route('showtimes.show', ['showtime' => $showtime->ulid]))
        ->assertOk();

    Booking::factory()->for($otherUser)->for($showtime)->pendingPayment()->withSeats(['A1'])->create([
        'cinema_id' => $cinema->id,
    ]);

    $response->assertInertia(fn (Assert $page) => $page
        ->where('seats.0.state', SeatState::Available->value)
        ->reloadOnly('seats', fn (Assert $reload) => $reload
            ->has('seats', 5)
            ->where('seats.0.label', 'A1')
            ->where('seats.0.state', SeatState::Held->value)
            ->missing('showtime')
            ->missing('studio')
            ->missing('pending_booking')
        )
    );
})->group('T-ST-02');

it('marks closing showtime as not bookable and returns 404 for deleted or disabled records', function (): void {
    $nowWib = CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Jakarta');
    $this->travelTo($nowWib);

    [$cinema, $studio, $film, $showtime] = makeSeatMapStudioWithFiveSeats();

    $closingShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $nowWib->addMinutes(9)->utc(),
        'ends_at' => $nowWib->addMinutes(129)->utc(),
    ]);

    $this->get(route('showtimes.show', ['showtime' => $closingShowtime->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('is_bookable', false)
            ->where('showtime.is_bookable', false)
        );

    $trashedShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->trashed()->create();
    $this->get(route('showtimes.show', ['showtime' => $trashedShowtime->ulid]))->assertNotFound();

    $cinema->is_enabled = false;
    $cinema->save();
    $this->get(route('showtimes.show', ['showtime' => $showtime->ulid]))->assertNotFound();

    $cinema->is_enabled = true;
    $cinema->save();
    $film->delete();
    $this->get(route('showtimes.show', ['showtime' => $showtime->ulid]))->assertNotFound();
})->group('T-ST-01');

it('keeps seat map query count constant and within budget for 48 and 140 seat studios', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));

    $cinema = Cinema::factory()->create();
    $film = Film::factory()->nowShowing()->create();
    $viewer = User::factory()->create();

    $premierStudio = Studio::factory()->for($cinema)->premier()->withSeats()->create();
    $largeStudio = Studio::factory()->for($cinema)->largeScreen()->withSeats()->create();

    $premierShowtime = Showtime::factory()->for($cinema)->for($premierStudio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-20 15:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-20 17:00:00', 'Asia/Jakarta')->utc(),
    ]);
    $largeShowtime = Showtime::factory()->for($cinema)->for($largeStudio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-20 18:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-20 20:00:00', 'Asia/Jakarta')->utc(),
    ]);

    expect(Seat::query()->where('studio_id', $premierStudio->id)->count())->toBe(48)
        ->and(Seat::query()->where('studio_id', $largeStudio->id)->count())->toBe(140)
        ->and(StudioFactory::buildSeatsPayload($largeStudio))->toHaveCount(140);

    $measureQueries = function (string $url, ?User $actingUser = null): int {
        $request = $actingUser !== null ? $this->actingAs($actingUser) : $this;
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request->get($url)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $guestPremierCount = $measureQueries(route('showtimes.show', ['showtime' => $premierShowtime->ulid]));
    $guestLargeCount = $measureQueries(route('showtimes.show', ['showtime' => $largeShowtime->ulid]));

    $authPremierCount = $measureQueries(route('showtimes.show', ['showtime' => $premierShowtime->ulid]), $viewer);
    $authLargeCount = $measureQueries(route('showtimes.show', ['showtime' => $largeShowtime->ulid]), $viewer);

    expect($guestPremierCount)->toBe($guestLargeCount)
        ->toBeLessThanOrEqual(6)
        ->and($authPremierCount)->toBe($authLargeCount)
        ->toBeLessThanOrEqual(6);
})->group('T-ST-20');

it('throttles seat map polling at 30 requests per minute and fails open when Redis is unavailable', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));

    [, , , $showtime] = makeSeatMapStudioWithFiveSeats();
    $url = route('showtimes.show', ['showtime' => $showtime->ulid]);

    for ($i = 0; $i < 29; $i++) {
        RateLimiter::hit('seat-polling:seat-polling|ip|10.90.0.1', 60);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.90.0.1'])->get($url)->assertOk();
    $blocked = $this->withServerVariables(['REMOTE_ADDR' => '10.90.0.1'])->get($url);
    $blocked->assertTooManyRequests();
    expect((int) $blocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    /** @var list<array{level: string, message: string, context: array<string, mixed>}> $logs */
    $logs = [];
    Log::listen(function (MessageLogged $event) use (&$logs): void {
        $logs[] = [
            'level' => $event->level,
            'message' => $event->message,
            'context' => $event->context,
        ];
    });

    $failingStore = new class implements Store
    {
        public function get($key): never
        {
            throw new RedisException('Connection refused');
        }

        public function many(array $keys): never
        {
            throw new RedisException('Connection refused');
        }

        public function put($key, $value, $seconds): never
        {
            throw new RedisException('Connection refused');
        }

        public function putMany(array $values, $seconds): never
        {
            throw new RedisException('Connection refused');
        }

        public function increment($key, $value = 1): never
        {
            throw new RedisException('Connection refused');
        }

        public function decrement($key, $value = 1): never
        {
            throw new RedisException('Connection refused');
        }

        public function forever($key, $value): never
        {
            throw new RedisException('Connection refused');
        }

        public function touch($key, $seconds): never
        {
            throw new RedisException('Connection refused');
        }

        public function forget($key): never
        {
            throw new RedisException('Connection refused');
        }

        public function flush(): never
        {
            throw new RedisException('Connection refused');
        }

        public function getPrefix(): string
        {
            return 'richie_test_';
        }
    };

    $failingLimiter = new CacheRateLimiter(new Repository($failingStore));
    $this->app->instance(CacheRateLimiter::class, $failingLimiter);
    RateLimiter::swap($failingLimiter);
    RateLimitCatalog::register($this->app);

    $this->withServerVariables(['REMOTE_ADDR' => '10.90.0.2'])->get($url)->assertOk();

    $warnings = array_values(array_filter(
        $logs,
        static fn (array $entry): bool => $entry['message'] === 'rate_limiter.store_unavailable'
            && ($entry['context']['policy'] ?? null) === 'fail_open',
    ));

    expect($warnings)->not->toBeEmpty();
})->group('T-ST-19');
