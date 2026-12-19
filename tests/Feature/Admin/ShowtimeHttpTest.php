<?php

declare(strict_types=1);

use App\Enums\DayType;
use App\Enums\StudioType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\PricingRule;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function b7SuperAdmin(): User
{
    return User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
}

function b7PricingFor(Cinema $cinema, int $weekday = 45000, int $weekend = 60000): void
{
    PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekday,
        'price' => $weekday,
    ]);
    PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekend,
        'price' => $weekend,
    ]);
}

it('creates a valid showtime via HTTP with WIB to UTC conversion, derived ends_at, snapshot price, and audit log', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));

    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->create([
        'duration_minutes' => 125,
        'release_date' => '2026-12-01',
    ]);
    b7PricingFor($cinema, 45000, 60000);
    $admin = User::factory()->cinemaAdmin($cinema)->withTwoFactor()->create();

    // Monday 2026-12-14 14:00 WIB -> 07:00 UTC (weekday default 45000)
    $this->actingAs($admin)
        ->post(route('admin.showtimes.store'), [
            'film' => $film->slug,
            'studio' => $studio->ulid,
            'starts_at' => '2026-12-14T14:00',
            'price_per_seat' => '',
        ])
        ->assertRedirect(route('admin.showtimes.index', absolute: false))
        ->assertSessionHas('flash.success');

    $showtime = Showtime::query()->where('studio_id', $studio->id)->firstOrFail();

    expect($showtime->starts_at->utc()->toIso8601String())->toBe('2026-12-14T07:00:00+00:00')
        ->and($showtime->ends_at->utc()->toIso8601String())->toBe('2026-12-14T09:05:00+00:00')
        ->and($showtime->price_per_seat)->toBe(45000)
        ->and(AuditLog::query()->where('event', 'data.showtime_created')->where('subject_id', $showtime->id)->exists())->toBeTrue();

    // Weekend slot with custom price override (Saturday 2026-12-19 19:00 WIB)
    $this->actingAs($admin)
        ->post(route('admin.showtimes.store'), [
            'film' => $film->slug,
            'studio' => $studio->ulid,
            'starts_at' => '2026-12-19T19:00',
            'price_per_seat' => 80000,
        ])
        ->assertRedirect(route('admin.showtimes.index', absolute: false))
        ->assertSessionHas('flash.success');

    $customShowtime = Showtime::query()
        ->where('studio_id', $studio->id)
        ->where('starts_at', CarbonImmutable::parse('2026-12-19 12:00:00', 'UTC'))
        ->firstOrFail();

    expect($customShowtime->price_per_seat)->toBe(80000);
})->group('T-AD-11');

it('rejects overlapping showtimes including the 15-minute cleaning gap via HTTP', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));

    $admin = b7SuperAdmin();
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->create([
        'duration_minutes' => 120,
        'release_date' => '2026-12-01',
    ]);
    b7PricingFor($cinema);

    // 14:00 - 16:00 WIB
    $existing = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-15 07:00:00', 'UTC'),
        'ends_at' => CarbonImmutable::parse('2026-12-15 09:00:00', 'UTC'),
        'price_per_seat' => 45000,
    ]);

    $this->actingAs($admin)
        ->from(route('admin.showtimes.create'))
        ->post(route('admin.showtimes.store'), [
            'film' => $film->slug,
            'studio' => $studio->ulid,
            'starts_at' => '2026-12-15T16:14',
            'price_per_seat' => 45000,
        ])
        ->assertRedirect(route('admin.showtimes.create', absolute: false))
        ->assertSessionHasErrors([
            'starts_at' => sprintf(
                'Jadwal bertabrakan dengan jadwal %s (2026-12-15 14:00-16:00 WIB) termasuk jeda pembersihan.',
                $existing->ulid,
            ),
        ]);

    $other = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-15 11:00:00', 'UTC'), // 18:00 WIB
        'ends_at' => CarbonImmutable::parse('2026-12-15 13:00:00', 'UTC'), // 20:00 WIB
        'price_per_seat' => 45000,
    ]);

    $this->actingAs($admin)
        ->from(route('admin.showtimes.edit', ['showtime' => $other->ulid]))
        ->put(route('admin.showtimes.update', ['showtime' => $other->ulid]), [
            'film' => $film->slug,
            'studio' => $studio->ulid,
            'starts_at' => '2026-12-15T16:10',
            'price_per_seat' => 45000,
            'updated_at' => $other->updated_at?->toIso8601String(),
        ])
        ->assertRedirect(route('admin.showtimes.edit', ['showtime' => $other->ulid], absolute: false))
        ->assertSessionHasErrors(['starts_at']);
})->group('T-AD-12', 'T-VL-13');

it('rejects changing schedule on booked showtimes while allowing price-only updates and preserving snapshots', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));

    $admin = b7SuperAdmin();
    $cinema = Cinema::factory()->create();
    $studioA = Studio::factory()->for($cinema)->regular()->create();
    $studioB = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->create(['duration_minutes' => 120, 'release_date' => '2026-12-01']);

    $showtime = Showtime::factory()->for($cinema)->for($studioA)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-15 07:00:00', 'UTC'), // 14:00 WIB
        'ends_at' => CarbonImmutable::parse('2026-12-15 09:00:00', 'UTC'),
        'price_per_seat' => 45000,
    ]);
    $paidBooking = Booking::factory()->for($showtime)->paid()->create([
        'seat_count' => 2,
        'unit_price' => 45000,
        'total_amount' => 90000,
    ]);

    // Changing time rejected
    $this->actingAs($admin)
        ->from(route('admin.showtimes.edit', ['showtime' => $showtime->ulid]))
        ->put(route('admin.showtimes.update', ['showtime' => $showtime->ulid]), [
            'film' => $film->slug,
            'studio' => $studioA->ulid,
            'starts_at' => '2026-12-15T18:00',
            'price_per_seat' => 45000,
            'updated_at' => $showtime->updated_at?->toIso8601String(),
        ])
        ->assertRedirect(route('admin.showtimes.edit', ['showtime' => $showtime->ulid], absolute: false))
        ->assertSessionHas('flash.error');

    // Changing studio rejected
    $this->actingAs($admin)
        ->from(route('admin.showtimes.edit', ['showtime' => $showtime->ulid]))
        ->put(route('admin.showtimes.update', ['showtime' => $showtime->ulid]), [
            'film' => $film->slug,
            'studio' => $studioB->ulid,
            'starts_at' => '2026-12-15T14:00',
            'price_per_seat' => 45000,
            'updated_at' => $showtime->updated_at?->toIso8601String(),
        ])
        ->assertRedirect(route('admin.showtimes.edit', ['showtime' => $showtime->ulid], absolute: false))
        ->assertSessionHas('flash.error');

    // Price-only edit succeeds even on a booked showtime whose starts_at is already in the past
    $pastShowtime = Showtime::factory()->for($cinema)->for($studioA)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-14 01:00:00', 'UTC'), // 08:00 WIB (before 10:00 WIB now)
        'ends_at' => CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'),
        'price_per_seat' => 45000,
    ]);
    $pastPaidBooking = Booking::factory()->for($pastShowtime)->paid()->create([
        'seat_count' => 2,
        'unit_price' => 45000,
        'total_amount' => 90000,
    ]);

    $this->actingAs($admin)
        ->put(route('admin.showtimes.update', ['showtime' => $pastShowtime->ulid]), [
            'film' => $film->slug,
            'studio' => $studioA->ulid,
            'starts_at' => '2026-12-14T08:00',
            'price_per_seat' => 70000,
            'updated_at' => $pastShowtime->updated_at?->toIso8601String(),
        ])
        ->assertRedirect(route('admin.showtimes.index', absolute: false))
        ->assertSessionHas('flash.success');

    expect($pastShowtime->fresh()?->price_per_seat)->toBe(70000)
        ->and($pastPaidBooking->fresh()?->unit_price)->toBe(45000)
        ->and($pastPaidBooking->fresh()?->total_amount)->toBe(90000)
        ->and($paidBooking->fresh()?->unit_price)->toBe(45000);
})->group('T-AD-14', 'T-AD-15');

it('blocks deleting showtimes with active bookings and soft-deletes unbooked showtimes via HTTP', function (): void {
    $admin = b7SuperAdmin();
    $booked = Showtime::factory()->create();
    Booking::factory()->for($booked)->pendingPayment()->create();

    $this->actingAs($admin)
        ->from(route('admin.showtimes.index'))
        ->delete(route('admin.showtimes.destroy', ['showtime' => $booked->ulid]))
        ->assertRedirect(route('admin.showtimes.index', absolute: false))
        ->assertSessionHas('flash.error');

    expect($booked->fresh())->not->toBeNull();

    $unbooked = Showtime::factory()->create();
    $this->actingAs($admin)
        ->delete(route('admin.showtimes.destroy', ['showtime' => $unbooked->ulid]))
        ->assertRedirect(route('admin.showtimes.index', absolute: false))
        ->assertSessionHas('flash.success');

    expect(Showtime::query()->find($unbooked->id))->toBeNull()
        ->and(Showtime::withTrashed()->find($unbooked->id)?->trashed())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'data.showtime_deleted')->where('subject_id', $unbooked->id)->exists())->toBeTrue();
})->group('T-AD-16');

it('enforces cinema scope with 404 on cross-cinema showtimes and scopes index results', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));

    $ownCinema = Cinema::factory()->create(['name' => 'Bioskop A']);
    $otherCinema = Cinema::factory()->create(['name' => 'Bioskop B']);
    $ownStudio = Studio::factory()->for($ownCinema)->regular()->create();
    $otherStudio = Studio::factory()->for($otherCinema)->regular()->create();
    $film = Film::factory()->create(['release_date' => '2026-12-01']);

    $ownShowtime = Showtime::factory()->for($ownCinema)->for($ownStudio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-15 07:00:00', 'UTC'),
        'ends_at' => CarbonImmutable::parse('2026-12-15 09:00:00', 'UTC'),
    ]);
    $otherShowtime = Showtime::factory()->for($otherCinema)->for($otherStudio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-15 07:00:00', 'UTC'),
        'ends_at' => CarbonImmutable::parse('2026-12-15 09:00:00', 'UTC'),
    ]);

    $cinemaAdmin = User::factory()->cinemaAdmin($ownCinema)->withTwoFactor()->create();

    $this->actingAs($cinemaAdmin)
        ->get(route('admin.showtimes.edit', ['showtime' => $otherShowtime->ulid]))
        ->assertNotFound();

    $this->actingAs($cinemaAdmin)
        ->put(route('admin.showtimes.update', ['showtime' => $otherShowtime->ulid]), [
            'film' => $film->slug,
            'studio' => $otherStudio->ulid,
            'starts_at' => '2026-12-15T14:00',
            'price_per_seat' => 50000,
            'updated_at' => $otherShowtime->updated_at?->toIso8601String(),
        ])
        ->assertNotFound();

    $this->actingAs($cinemaAdmin)
        ->delete(route('admin.showtimes.destroy', ['showtime' => $otherShowtime->ulid]))
        ->assertNotFound();

    // Creating a showtime using another cinema's studio is rejected
    $this->actingAs($cinemaAdmin)
        ->post(route('admin.showtimes.store'), [
            'film' => $film->slug,
            'studio' => $otherStudio->ulid,
            'starts_at' => '2026-12-16T14:00',
            'price_per_seat' => 45000,
        ])
        ->assertSessionHasErrors(['studio']);

    $this->actingAs($cinemaAdmin)
        ->get(route('admin.showtimes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/showtimes/index')
            ->has('showtimes.data', 1)
            ->where('showtimes.data.0.ulid', $ownShowtime->ulid)
            ->has('cinemas', 0)
            ->missing('showtimes.data.0.id')
            ->missing('auth.user.id')
        );
})->group('T-AD-17', 'T-AZ-20', 'T-AZ-21');

it('returns HTTP 409 when updating a showtime with stale updated_at', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));

    $admin = b7SuperAdmin();
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->create(['release_date' => '2026-12-01']);
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-15 07:00:00', 'UTC'),
        'ends_at' => CarbonImmutable::parse('2026-12-15 09:00:00', 'UTC'),
        'price_per_seat' => 45000,
    ]);

    $this->actingAs($admin)
        ->putJson(route('admin.showtimes.update', ['showtime' => $showtime->ulid]), [
            'film' => $film->slug,
            'studio' => $studio->ulid,
            'starts_at' => '2026-12-15T14:00',
            'price_per_seat' => 55000,
            'updated_at' => $showtime->updated_at?->subMinute()->toIso8601String(),
        ])
        ->assertStatus(409);
})->group('T-AD-28', 'T-VL-20');

it('keeps showtime index query count constant, ignores invalid sort and per_page, and omits internal ids', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));

    $admin = b7SuperAdmin();
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->create(['release_date' => '2026-12-01']);

    for ($i = 0; $i < 3; $i++) {
        $start = CarbonImmutable::parse('2026-12-15 03:00:00', 'UTC')->addHours($i * 3);
        Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
            'starts_at' => $start,
            'ends_at' => $start->addHours(2),
        ]);
    }

    $this->actingAs($admin)
        ->get(route('admin.showtimes.index', ['sort' => 'id', 'per_page' => 999]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/showtimes/index')
            ->where('filters.sort', 'starts_at')
            ->where('filters.per_page', 20)
            ->missing('showtimes.data.0.id')
            ->missing('showtimes.data.0.studio.id')
            ->missing('showtimes.data.0.film.id')
            ->missing('auth.user.id')
        );

    $measure = function () use ($admin): int {
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $this->actingAs($admin)->get(route('admin.showtimes.index'))->assertOk();

        return $queries;
    };

    $smallQueries = $measure();

    for ($i = 0; $i < 8; $i++) {
        $start = CarbonImmutable::parse('2026-12-17 03:00:00', 'UTC')->addHours($i * 3);
        Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
            'starts_at' => $start,
            'ends_at' => $start->addHours(2),
        ]);
    }

    $largeQueries = $measure();

    expect($largeQueries)->toBe($smallQueries);
})->group('T-AD-29');

it('enforces boundary validation rules on showtime store requests', function (): void {
    $nowWib = CarbonImmutable::create(2026, 12, 14, 10, 0, 0, 'Asia/Jakarta');
    $this->travelTo($nowWib->utc());

    $admin = b7SuperAdmin();
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $releasedFilm = Film::factory()->create(['release_date' => '2026-12-01']);
    $futureFilm = Film::factory()->create(['release_date' => '2026-12-25']);
    $deletedFilm = Film::factory()->trashed()->create(['release_date' => '2026-12-01']);

    $maxDays = (int) config('richie_cinema.showtime_max_days_ahead', 90);

    // Past time
    $this->actingAs($admin)
        ->post(route('admin.showtimes.store'), [
            'film' => $releasedFilm->slug,
            'studio' => $studio->ulid,
            'starts_at' => $nowWib->subMinute()->format('Y-m-d\TH:i'),
            'price_per_seat' => 45000,
        ])
        ->assertSessionHasErrors(['starts_at']);

    // Beyond max days ahead
    $this->actingAs($admin)
        ->post(route('admin.showtimes.store'), [
            'film' => $releasedFilm->slug,
            'studio' => $studio->ulid,
            'starts_at' => $nowWib->addDays($maxDays)->addMinute()->format('Y-m-d\TH:i'),
            'price_per_seat' => 45000,
        ])
        ->assertSessionHasErrors(['starts_at']);

    // Before film release date
    $this->actingAs($admin)
        ->post(route('admin.showtimes.store'), [
            'film' => $futureFilm->slug,
            'studio' => $studio->ulid,
            'starts_at' => '2026-12-24T23:59',
            'price_per_seat' => 45000,
        ])
        ->assertSessionHasErrors(['starts_at']);

    // Bad datetime format
    $this->actingAs($admin)
        ->post(route('admin.showtimes.store'), [
            'film' => $releasedFilm->slug,
            'studio' => $studio->ulid,
            'starts_at' => '2026-12-20 14:00',
            'price_per_seat' => 45000,
        ])
        ->assertSessionHasErrors(['starts_at']);

    // Soft-deleted film
    $this->actingAs($admin)
        ->post(route('admin.showtimes.store'), [
            'film' => $deletedFilm->slug,
            'studio' => $studio->ulid,
            'starts_at' => '2026-12-20T14:00',
            'price_per_seat' => 45000,
        ])
        ->assertSessionHasErrors(['film']);

    // Price out of bounds and non-integer
    $this->actingAs($admin)
        ->post(route('admin.showtimes.store'), [
            'film' => $releasedFilm->slug,
            'studio' => $studio->ulid,
            'starts_at' => '2026-12-20T14:00',
            'price_per_seat' => 999,
        ])
        ->assertSessionHasErrors(['price_per_seat']);

    $this->actingAs($admin)
        ->post(route('admin.showtimes.store'), [
            'film' => $releasedFilm->slug,
            'studio' => $studio->ulid,
            'starts_at' => '2026-12-20T14:00',
            'price_per_seat' => 1000001,
        ])
        ->assertSessionHasErrors(['price_per_seat']);

    $this->actingAs($admin)
        ->post(route('admin.showtimes.store'), [
            'film' => $releasedFilm->slug,
            'studio' => $studio->ulid,
            'starts_at' => '2026-12-20T14:00',
            'price_per_seat' => 45000.5,
        ])
        ->assertSessionHasErrors(['price_per_seat']);
})->group('T-VL-01', 'T-VL-12', 'T-VL-11');
