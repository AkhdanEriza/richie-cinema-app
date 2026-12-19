<?php

declare(strict_types=1);

use App\Enums\DayType;
use App\Enums\StudioType;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\PricingRule;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function b6SuperAdmin(): User
{
    return User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
}

it('lets cinema admin create a studio scoped to own cinema and save a valid layout via HTTP', function (): void {
    $ownCinema = Cinema::factory()->create(['slug' => 'bioskop-sendiri']);
    $otherCinema = Cinema::factory()->create(['slug' => 'bioskop-lain']);
    $cinemaAdmin = User::factory()->cinemaAdmin($ownCinema)->withTwoFactor()->create();

    $response = $this->actingAs($cinemaAdmin)->post(route('admin.studios.store'), [
        'cinema' => $otherCinema->slug, // must be ignored for cinema admin
        'name' => 'Studio Utama',
        'type' => StudioType::Regular->value,
        'grid_rows' => 2,
        'grid_cols' => 4,
    ]);

    $studio = Studio::query()->where('name', 'Studio Utama')->firstOrFail();

    expect($studio->cinema_id)->toBe($ownCinema->id);
    $response->assertRedirect(route('admin.studios.layout.edit', ['studio' => $studio->ulid], absolute: false));

    $this->actingAs($cinemaAdmin)
        ->put(route('admin.studios.layout.update', ['studio' => $studio->ulid]), [
            'seats' => [
                ['row_label' => 'a', 'number' => '1', 'grid_row' => '1', 'grid_col' => '1', 'is_enabled' => '1'],
                ['row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 3, 'is_enabled' => false],
                ['row_label' => 'B', 'number' => 1, 'grid_row' => 2, 'grid_col' => 1],
            ],
            'updated_at' => $studio->updated_at?->toIso8601String(),
        ])
        ->assertRedirect(route('admin.studios.layout.edit', ['studio' => $studio->ulid], absolute: false))
        ->assertSessionHas('flash.success');

    $saved = Seat::query()->where('studio_id', $studio->id)->orderBy('grid_row')->orderBy('grid_col')->get();
    expect($saved)->toHaveCount(3)
        ->and($saved[0]->row_label.$saved[0]->number)->toBe('A1')
        ->and($saved[1]->grid_col)->toBe(3)
        ->and($saved[1]->is_enabled)->toBeFalse()
        ->and($saved[2]->is_enabled)->toBeTrue();
})->group('T-AD-07');

it('rejects structural layout changes via HTTP when studio has upcoming showtimes', function (): void {
    $admin = b6SuperAdmin();
    $studio = Studio::factory()->create(['grid_rows' => 2, 'grid_cols' => 2]);
    Seat::query()->create(['studio_id' => $studio->id, 'row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1]);
    Showtime::factory()->for($studio)->create([
        'cinema_id' => $studio->cinema_id,
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHours(2),
    ]);

    $this->actingAs($admin)
        ->from(route('admin.studios.layout.edit', ['studio' => $studio->ulid]))
        ->put(route('admin.studios.layout.update', ['studio' => $studio->ulid]), [
            'seats' => [
                ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => true],
                ['row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 2, 'is_enabled' => true],
            ],
            'updated_at' => $studio->updated_at?->toIso8601String(),
        ])
        ->assertRedirect(route('admin.studios.layout.edit', ['studio' => $studio->ulid], absolute: false))
        ->assertSessionHas('flash.error');

    expect(Seat::query()->where('studio_id', $studio->id)->count())->toBe(1);
})->group('T-AD-08');

it('rejects disabling a seat with active claim via HTTP', function (): void {
    $admin = b6SuperAdmin();
    $studio = Studio::factory()->create(['grid_rows' => 1, 'grid_cols' => 2]);
    $seat = Seat::query()->create(['studio_id' => $studio->id, 'row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1]);
    $showtime = Showtime::factory()->for($studio)->create([
        'cinema_id' => $studio->cinema_id,
        'starts_at' => now()->addHours(3),
        'ends_at' => now()->addHours(5),
    ]);
    $booking = Booking::factory()->for($showtime)->create();
    BookingSeat::query()->create([
        'booking_id' => $booking->id,
        'showtime_id' => $showtime->id,
        'studio_id' => $studio->id,
        'seat_id' => $seat->id,
        'expires_at' => now()->addMinutes(5),
    ]);

    $this->actingAs($admin)
        ->from(route('admin.studios.layout.edit', ['studio' => $studio->ulid]))
        ->put(route('admin.studios.layout.update', ['studio' => $studio->ulid]), [
            'seats' => [
                ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => false],
            ],
            'updated_at' => $studio->updated_at?->toIso8601String(),
        ])
        ->assertRedirect(route('admin.studios.layout.edit', ['studio' => $studio->ulid], absolute: false))
        ->assertSessionHas('flash.error', fn (string $msg): bool => str_contains($msg, 'A1'));

    expect($seat->fresh()?->is_enabled)->toBeTrue();
})->group('T-AD-09', 'T-ST-21');

it('updates pricing rules via HTTP scoped to cinema admin own cinema while preserving existing showtimes', function (): void {
    $ownCinema = Cinema::factory()->create(['slug' => 'bioskop-a']);
    $otherCinema = Cinema::factory()->create(['slug' => 'bioskop-b']);
    $cinemaAdmin = User::factory()->cinemaAdmin($ownCinema)->withTwoFactor()->create();

    $ownRule = PricingRule::query()->create([
        'cinema_id' => $ownCinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekday,
        'price' => 45000,
    ]);
    $otherRule = PricingRule::query()->create([
        'cinema_id' => $otherCinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekday,
        'price' => 40000,
    ]);

    $studio = Studio::factory()->for($ownCinema)->regular()->create();
    $film = Film::factory()->create(['release_date' => '2026-12-01']);
    $existingShowtime = Showtime::factory()->for($ownCinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 16, 7, 0, 0, 'UTC'),
        'ends_at' => CarbonImmutable::create(2026, 12, 16, 9, 0, 0, 'UTC'),
        'price_per_seat' => 45000,
    ]);

    $this->actingAs($cinemaAdmin)
        ->put(route('admin.pricing-rules.update'), [
            'cinema' => $otherCinema->slug, // ignored for cinema admin
            'rules' => [
                ['studio_type' => 'regular', 'day_type' => 'weekday', 'price' => 55000],
            ],
            'updated_at' => $ownRule->updated_at?->toIso8601String(),
        ])
        ->assertRedirect(route('admin.pricing-rules.index', absolute: false))
        ->assertSessionHas('flash.success');

    expect($ownRule->fresh()?->price)->toBe(55000)
        ->and($otherRule->fresh()?->price)->toBe(40000)
        ->and($existingShowtime->fresh()?->price_per_seat)->toBe(45000);
})->group('T-AD-10');

it('returns 404 when cinema admin accesses another cinema studio endpoints and scopes index pages', function (): void {
    $ownCinema = Cinema::factory()->create(['name' => 'Bioskop A']);
    $otherCinema = Cinema::factory()->create(['name' => 'Bioskop B']);
    $ownStudio = Studio::factory()->for($ownCinema)->create(['name' => 'Studio Milik A']);
    $otherStudio = Studio::factory()->for($otherCinema)->create(['name' => 'Studio Milik B']);
    $cinemaAdmin = User::factory()->cinemaAdmin($ownCinema)->withTwoFactor()->create();

    $this->actingAs($cinemaAdmin)->get(route('admin.studios.edit', ['studio' => $otherStudio->ulid]))->assertNotFound();
    $this->actingAs($cinemaAdmin)->put(route('admin.studios.update', ['studio' => $otherStudio->ulid]), [
        'name' => 'Ubah',
        'type' => 'regular',
        'grid_rows' => 5,
        'grid_cols' => 5,
        'updated_at' => $otherStudio->updated_at?->toIso8601String(),
    ])->assertNotFound();
    $this->actingAs($cinemaAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->delete(route('admin.studios.destroy', ['studio' => $otherStudio->ulid]))
        ->assertNotFound();
    $this->actingAs($cinemaAdmin)->get(route('admin.studios.layout.edit', ['studio' => $otherStudio->ulid]))->assertNotFound();
    $this->actingAs($cinemaAdmin)->put(route('admin.studios.layout.update', ['studio' => $otherStudio->ulid]), [
        'seats' => [['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1]],
        'updated_at' => $otherStudio->updated_at?->toIso8601String(),
    ])->assertNotFound();

    $this->actingAs($cinemaAdmin)
        ->get(route('admin.studios.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/studios/index')
            ->has('studios.data', 1)
            ->where('studios.data.0.ulid', $ownStudio->ulid)
            ->where('studios.data.0.name', 'Studio Milik A')
            ->missing('studios.data.0.id')
        );

    $this->actingAs($cinemaAdmin)
        ->get(route('admin.pricing-rules.index', ['cinema' => $otherCinema->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/pricing-rules/index')
            ->where('selected_cinema.slug', $ownCinema->slug)
            ->has('cinemas', 0)
            ->missing('selected_cinema.id')
        );
})->group('T-AD-17', 'T-AZ-20', 'T-AZ-21');

it('returns HTTP 409 on stale updated_at for studio, layout, and pricing rule updates', function (): void {
    $admin = b6SuperAdmin();
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create(['grid_rows' => 2, 'grid_cols' => 2]);
    $rule = PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekday,
        'price' => 45000,
    ]);

    $staleStudioToken = $studio->updated_at?->subMinute()->toIso8601String();
    $staleRuleToken = $rule->updated_at?->subMinute()->toIso8601String();

    $this->actingAs($admin)
        ->putJson(route('admin.studios.update', ['studio' => $studio->ulid]), [
            'name' => 'Studio Stale',
            'type' => 'regular',
            'grid_rows' => 2,
            'grid_cols' => 2,
            'updated_at' => $staleStudioToken,
        ])
        ->assertStatus(409);

    $this->actingAs($admin)
        ->putJson(route('admin.studios.layout.update', ['studio' => $studio->ulid]), [
            'seats' => [['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => true]],
            'updated_at' => $staleStudioToken,
        ])
        ->assertStatus(409);

    $this->actingAs($admin)
        ->putJson(route('admin.pricing-rules.update'), [
            'cinema' => $cinema->slug,
            'rules' => [['studio_type' => 'regular', 'day_type' => 'weekday', 'price' => 50000]],
            'updated_at' => $staleRuleToken,
        ])
        ->assertStatus(409);
})->group('T-AD-28');

it('keeps studio index query count constant, ignores out-of-whitelist sort, and omits internal ids', function (): void {
    $admin = b6SuperAdmin();
    $cinema = Cinema::factory()->create();
    Studio::factory()->count(3)->for($cinema)->create();

    $this->actingAs($admin)
        ->get(route('admin.studios.index', ['sort' => 'id', 'per_page' => 999]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/studios/index')
            ->where('filters.sort', 'name')
            ->where('filters.per_page', 20)
            ->missing('studios.data.0.id')
            ->missing('auth.user.id')
        );

    $studio = Studio::factory()->for($cinema)->create(['grid_rows' => 2, 'grid_cols' => 2]);
    Seat::query()->create(['studio_id' => $studio->id, 'row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1]);

    $this->actingAs($admin)
        ->get(route('admin.studios.layout.edit', ['studio' => $studio->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/studios/layout')
            ->missing('studio.id')
            ->missing('seats.0.id')
        );

    $measure = function () use ($admin): int {
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $this->actingAs($admin)->get(route('admin.studios.index'))->assertOk();

        return $queries;
    };

    $smallQueries = $measure();
    Studio::factory()->count(8)->for($cinema)->create();
    $largeQueries = $measure();

    expect($largeQueries)->toBe($smallQueries);
})->group('T-AD-29');

it('enforces boundary validation rules on studio, seat layout, and pricing rule requests', function (): void {
    $admin = b6SuperAdmin();
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create(['name' => 'Studio Ada', 'grid_rows' => 2, 'grid_cols' => 2]);

    // Studio boundaries & unique name per cinema
    $this->actingAs($admin)
        ->post(route('admin.studios.store'), [
            'cinema' => $cinema->slug,
            'name' => 'Studio Ada',
            'type' => 'invalid_type',
            'grid_rows' => 31,
            'grid_cols' => 0,
        ])
        ->assertSessionHasErrors(['name', 'type', 'grid_rows', 'grid_cols']);

    $this->actingAs($admin)
        ->post(route('admin.studios.store'), [
            'cinema' => $cinema->slug,
            'name' => str_repeat('a', 61),
            'type' => 'regular',
            'grid_rows' => 1,
            'grid_cols' => 41,
        ])
        ->assertSessionHasErrors(['name', 'grid_cols']);

    // Layout empty, duplicate label, out of bounds
    $this->actingAs($admin)
        ->put(route('admin.studios.layout.update', ['studio' => $studio->ulid]), [
            'seats' => [],
            'updated_at' => $studio->updated_at?->toIso8601String(),
        ])
        ->assertSessionHasErrors(['seats']);

    $this->actingAs($admin)
        ->put(route('admin.studios.layout.update', ['studio' => $studio->ulid]), [
            'seats' => [
                ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1],
                ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 2],
            ],
            'updated_at' => $studio->updated_at?->toIso8601String(),
        ])
        ->assertSessionHasErrors(['seats']);

    $this->actingAs($admin)
        ->put(route('admin.studios.layout.update', ['studio' => $studio->ulid]), [
            'seats' => [
                ['row_label' => 'A', 'number' => 1, 'grid_row' => 3, 'grid_col' => 1],
            ],
            'updated_at' => $studio->updated_at?->toIso8601String(),
        ])
        ->assertSessionHasErrors(['seats']);

    // Pricing rule boundaries & duplicate combination
    $this->actingAs($admin)
        ->put(route('admin.pricing-rules.update'), [
            'cinema' => $cinema->slug,
            'rules' => [
                ['studio_type' => 'regular', 'day_type' => 'weekday', 'price' => 999],
                ['studio_type' => 'regular', 'day_type' => 'weekend', 'price' => 1000001],
            ],
        ])
        ->assertSessionHasErrors(['rules.0.price', 'rules.1.price']);

    $this->actingAs($admin)
        ->put(route('admin.pricing-rules.update'), [
            'cinema' => $cinema->slug,
            'rules' => [
                ['studio_type' => 'regular', 'day_type' => 'weekday', 'price' => 45000.5],
            ],
        ])
        ->assertSessionHasErrors(['rules.0.price']);

    $this->actingAs($admin)
        ->put(route('admin.pricing-rules.update'), [
            'cinema' => $cinema->slug,
            'rules' => [
                ['studio_type' => 'regular', 'day_type' => 'weekday', 'price' => 45000],
                ['studio_type' => 'regular', 'day_type' => 'weekday', 'price' => 50000],
            ],
        ])
        ->assertSessionHasErrors(['rules']);
})->group('T-VL-01', 'T-VL-11', 'T-VL-14');

it('enforces password confirmation when deleting a studio and blocks deleting one with showtimes', function (): void {
    $admin = b6SuperAdmin();
    $studio = Studio::factory()->create();

    $this->actingAs($admin)
        ->delete(route('admin.studios.destroy', ['studio' => $studio->ulid]))
        ->assertRedirect(route('password.confirm', absolute: false));

    $showtime = Showtime::factory()->for($studio)->create(['cinema_id' => $studio->cinema_id]);

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->from(route('admin.studios.index'))
        ->delete(route('admin.studios.destroy', ['studio' => $studio->ulid]))
        ->assertRedirect(route('admin.studios.index', absolute: false))
        ->assertSessionHas('flash.error');

    expect($studio->fresh())->not->toBeNull();

    $showtime->forceDelete();

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->delete(route('admin.studios.destroy', ['studio' => $studio->ulid]))
        ->assertRedirect(route('admin.studios.index', absolute: false))
        ->assertSessionHas('flash.success');

    expect($studio->fresh())->toBeNull();
})->group('T-AD-07');
