<?php

declare(strict_types=1);

use App\Authorization\CinemaScope;
use App\Enums\StudioType;
use App\Enums\UserRole;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;

it('creates user roles and cinema staff assignments via UserFactory states', function (): void {
    $cinema = Cinema::factory()->create();

    $customer = User::factory()->customer()->create();
    $superAdmin = User::factory()->superAdmin()->withTwoFactor()->create();
    $cinemaAdmin = User::factory()->cinemaAdmin($cinema)->create();
    $validator = User::factory()->validator($cinema)->create();
    $disabledCinema = Cinema::factory()->disabled()->create();

    expect($customer->role)->toBe(UserRole::Customer)
        ->and($superAdmin->role)->toBe(UserRole::SuperAdmin)
        ->and($superAdmin->two_factor_confirmed_at)->not->toBeNull()
        ->and($cinemaAdmin->role)->toBe(UserRole::CinemaAdmin)
        ->and(CinemaScope::for($cinemaAdmin)->cinemaId())->toBe($cinema->id)
        ->and($validator->role)->toBe(UserRole::Validator)
        ->and(CinemaScope::for($validator)->cinemaId())->toBe($cinema->id)
        ->and($disabledCinema->is_enabled)->toBeFalse();
});

it('builds studio layouts and seats for regular, premier, and large_screen types', function (): void {
    $regular = Studio::factory()->regular()->withSeats()->create();
    $premier = Studio::factory()->premier()->withSeats()->create();
    $largeScreen = Studio::factory()->largeScreen()->withSeats()->create();

    expect($regular->type)->toBe(StudioType::Regular)
        ->and($regular->seats()->count())->toBe(96)
        ->and($regular->seats()->where('grid_col', 7)->count())->toBe(0)
        ->and($regular->seats()->where('row_label', 'A')->where('number', 7)->value('grid_col'))->toBe(8)
        ->and($premier->type)->toBe(StudioType::Premier)
        ->and($premier->seats()->count())->toBe(48)
        ->and($largeScreen->type)->toBe(StudioType::LargeScreen)
        ->and($largeScreen->seats()->count())->toBe(140)
        ->and($largeScreen->seats()->where('grid_col', 8)->count())->toBe(0);
});

it('creates films and showtimes with consistent composite cinema_id and time states', function (): void {
    $nowShowing = Film::factory()->nowShowing()->create();
    $comingSoon = Film::factory()->comingSoon()->create();
    $trashedFilm = Film::factory()->trashed()->create();

    expect($nowShowing->release_date->toDateString())->toBeLessThanOrEqual(now('Asia/Jakarta')->toDateString())
        ->and($comingSoon->release_date->toDateString())->toBeGreaterThan(now('Asia/Jakarta')->toDateString())
        ->and($trashedFilm->trashed())->toBeTrue();

    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create();

    $defaultShowtime = Showtime::factory()->for($studio)->for($nowShowing)->upcoming()->create();
    $closedShowtime = Showtime::factory()->for($cinema)->closed()->create();
    $pastShowtime = Showtime::factory()->past()->create();
    $trashedShowtime = Showtime::factory()->trashed()->create();

    expect($defaultShowtime->cinema_id)->toBe($cinema->id)
        ->and($defaultShowtime->studio_id)->toBe($studio->id)
        ->and((int) $defaultShowtime->ends_at->diffInMinutes($defaultShowtime->starts_at, true))->toBe($nowShowing->duration_minutes)
        ->and($closedShowtime->cinema_id)->toBe($cinema->id)
        ->and($closedShowtime->starts_at->isFuture())->toBeTrue()
        ->and($closedShowtime->starts_at->lessThanOrEqualTo(now()->utc()->addMinutes((int) config('richie_cinema.booking_close_minutes_before', 10))))->toBeTrue()
        ->and($pastShowtime->starts_at->isPast())->toBeTrue()
        ->and($trashedShowtime->trashed())->toBeTrue();
});
