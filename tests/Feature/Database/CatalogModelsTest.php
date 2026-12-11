<?php

declare(strict_types=1);

use App\Authorization\CinemaScope;
use App\Enums\AgeRating;
use App\Enums\AuditCategory;
use App\Enums\DayType;
use App\Enums\StudioType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Cinema;
use App\Models\CinemaStaff;
use App\Models\Film;
use App\Models\Genre;
use App\Models\PricingRule;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Support\Str;

it('defines catalog enums with expected backed values', function (): void {
    expect(array_map(static fn (StudioType $type): string => $type->value, StudioType::cases()))
        ->toBe(['regular', 'premier', 'large_screen'])
        ->and(array_map(static fn (DayType $type): string => $type->value, DayType::cases()))
        ->toBe(['weekday', 'weekend'])
        ->and(array_map(static fn (AgeRating $rating): string => $rating->value, AgeRating::cases()))
        ->toBe(['SU', '13+', '17+', '21+']);
});

it('configures catalog models, casts, ulids, soft deletes, route keys, and relationships', function (): void {
    $cinema = Cinema::query()->create([
        'slug' => 'aeon-deltamas-xxi',
        'name' => 'AEON Mall Deltamas XXI',
        'city' => 'Cikarang Pusat',
        'address' => 'Jl. Deltamas Boulevard',
        'phone' => '021-5550101',
    ])->refresh();

    expect($cinema->getRouteKeyName())->toBe('slug')
        ->and($cinema->is_enabled)->toBeTrue();

    expect(fn (): Cinema => Cinema::query()->create([
        'slug' => 'blocked-cinema',
        'name' => 'Blocked',
        'city' => 'Cikarang',
        'address' => 'Jl. Test',
        'is_enabled' => false,
    ]))->toThrow(MassAssignmentException::class);

    $staffUser = User::factory()->withRole(UserRole::CinemaAdmin)->create();
    $staffAssignment = CinemaStaff::query()->create([
        'user_id' => $staffUser->id,
        'cinema_id' => $cinema->id,
    ]);

    expect(CinemaScope::for($staffUser)->cinemaId())->toBe($cinema->id);

    $studio = Studio::query()->create([
        'cinema_id' => $cinema->id,
        'name' => 'Studio 1',
        'type' => StudioType::Premier,
        'grid_rows' => 6,
        'grid_cols' => 8,
    ])->refresh();

    expect(Str::isUlid($studio->ulid))->toBeTrue()
        ->and($studio->type)->toBe(StudioType::Premier)
        ->and($studio->grid_rows)->toBe(6)
        ->and($studio->grid_cols)->toBe(8);

    expect(fn (): Studio => Studio::query()->create([
        'ulid' => strtolower((string) Str::ulid()),
        'cinema_id' => $cinema->id,
        'name' => 'Blocked Studio',
        'grid_rows' => 5,
        'grid_cols' => 5,
    ]))->toThrow(MassAssignmentException::class);

    $seat = Seat::query()->create([
        'studio_id' => $studio->id,
        'row_label' => 'A',
        'number' => 1,
        'grid_row' => 1,
        'grid_col' => 1,
    ])->refresh();

    expect($seat->is_enabled)->toBeTrue()
        ->and($seat->number)->toBe(1);

    expect(fn (): Seat => Seat::query()->create([
        'studio_id' => $studio->id,
        'row_label' => 'A',
        'number' => 2,
        'grid_row' => 1,
        'grid_col' => 2,
        'is_enabled' => false,
    ]))->toThrow(MassAssignmentException::class);

    $pricingRule = PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Premier,
        'day_type' => DayType::Weekend,
        'price' => 100000,
    ])->refresh();

    expect($pricingRule->studio_type)->toBe(StudioType::Premier)
        ->and($pricingRule->day_type)->toBe(DayType::Weekend)
        ->and($pricingRule->price)->toBe(100000);

    $genre = Genre::query()->create([
        'slug' => 'thriller',
        'name' => 'Thriller',
    ]);

    $film = Film::query()->create([
        'slug' => 'bayangan-di-ujung-senja',
        'title' => 'Bayangan di Ujung Senja',
        'synopsis' => 'Film thriller fiktif.',
        'duration_minutes' => 118,
        'age_rating' => AgeRating::SeventeenPlus,
        'release_date' => '2026-11-20',
    ])->refresh();
    $film->genres()->attach($genre);

    expect($film->getRouteKeyName())->toBe('slug')
        ->and($film->age_rating)->toBe(AgeRating::SeventeenPlus)
        ->and($film->release_date)->toBeInstanceOf(CarbonImmutable::class);

    $showtime = Showtime::query()->create([
        'cinema_id' => $cinema->id,
        'studio_id' => $studio->id,
        'film_id' => $film->id,
        'starts_at' => '2026-12-13 06:00:00',
        'ends_at' => '2026-12-13 07:58:00',
        'price_per_seat' => 100000,
    ])->refresh();

    expect($showtime->getRouteKeyName())->toBe('ulid')
        ->and(Str::isUlid($showtime->ulid))->toBeTrue()
        ->and($showtime->starts_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($showtime->ends_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($showtime->price_per_seat)->toBe(100000);

    expect(fn (): Showtime => Showtime::query()->create([
        'ulid' => strtolower((string) Str::ulid()),
        'cinema_id' => $cinema->id,
        'studio_id' => $studio->id,
        'film_id' => $film->id,
        'starts_at' => '2026-12-13 09:00:00',
        'ends_at' => '2026-12-13 10:58:00',
        'price_per_seat' => 100000,
    ]))->toThrow(MassAssignmentException::class);

    $audit = AuditLog::query()->create([
        'occurred_at' => now(),
        'category' => AuditCategory::Data,
        'event' => 'data.showtime_created',
        'actor_user_id' => $staffUser->id,
        'cinema_id' => $cinema->id,
    ]);

    $cinema->load(['staff', 'studios', 'pricingRules', 'showtimes', 'auditLogs']);
    $staffUser->load('cinemaStaff');
    $staffAssignment->load(['user', 'cinema']);
    $studio->load(['cinema', 'seats', 'showtimes']);
    $seat->load('studio');
    $pricingRule->load('cinema');
    $film->load(['genres', 'showtimes']);
    $genre->load('films');
    $showtime->load(['cinema', 'studio', 'film']);
    $audit->load('cinema');

    expect($cinema->staff)->toHaveCount(1)
        ->and($cinema->studios)->toHaveCount(1)
        ->and($cinema->pricingRules)->toHaveCount(1)
        ->and($cinema->showtimes)->toHaveCount(1)
        ->and($cinema->auditLogs)->toHaveCount(1)
        ->and($staffUser->cinemaStaff?->is($staffAssignment))->toBeTrue()
        ->and($staffAssignment->user?->is($staffUser))->toBeTrue()
        ->and($staffAssignment->cinema?->is($cinema))->toBeTrue()
        ->and($studio->cinema?->is($cinema))->toBeTrue()
        ->and($studio->seats)->toHaveCount(1)
        ->and($studio->showtimes)->toHaveCount(1)
        ->and($seat->studio?->is($studio))->toBeTrue()
        ->and($pricingRule->cinema?->is($cinema))->toBeTrue()
        ->and($film->genres)->toHaveCount(1)
        ->and($film->showtimes)->toHaveCount(1)
        ->and($genre->films)->toHaveCount(1)
        ->and($showtime->cinema?->is($cinema))->toBeTrue()
        ->and($showtime->studio?->is($studio))->toBeTrue()
        ->and($showtime->film?->is($film))->toBeTrue()
        ->and($audit->cinema?->is($cinema))->toBeTrue();

    $showtime->delete();
    $film->delete();

    expect($showtime->fresh()?->deleted_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($film->fresh()?->deleted_at)->toBeInstanceOf(CarbonImmutable::class);
});

it('scopes catalog models by CinemaScope', function (): void {
    $cinemaOne = Cinema::query()->create([
        'slug' => 'scope-one',
        'name' => 'Scope One',
        'city' => 'Cikarang',
        'address' => 'Jl. 1',
    ]);
    $cinemaTwo = Cinema::query()->create([
        'slug' => 'scope-two',
        'name' => 'Scope Two',
        'city' => 'Cikarang',
        'address' => 'Jl. 2',
    ]);

    $staffOne = User::factory()->withRole(UserRole::CinemaAdmin)->create();
    $staffTwo = User::factory()->withRole(UserRole::CinemaAdmin)->create();

    CinemaStaff::query()->create(['user_id' => $staffOne->id, 'cinema_id' => $cinemaOne->id]);
    CinemaStaff::query()->create(['user_id' => $staffTwo->id, 'cinema_id' => $cinemaTwo->id]);

    $studioOne = Studio::query()->create([
        'cinema_id' => $cinemaOne->id,
        'name' => 'Studio A',
        'type' => StudioType::Regular,
        'grid_rows' => 5,
        'grid_cols' => 5,
    ]);
    $studioTwo = Studio::query()->create([
        'cinema_id' => $cinemaTwo->id,
        'name' => 'Studio B',
        'type' => StudioType::Regular,
        'grid_rows' => 5,
        'grid_cols' => 5,
    ]);

    $seatOne = Seat::query()->create([
        'studio_id' => $studioOne->id,
        'row_label' => 'A',
        'number' => 1,
        'grid_row' => 1,
        'grid_col' => 1,
    ]);
    $seatTwo = Seat::query()->create([
        'studio_id' => $studioTwo->id,
        'row_label' => 'A',
        'number' => 1,
        'grid_row' => 1,
        'grid_col' => 1,
    ]);

    PricingRule::query()->create([
        'cinema_id' => $cinemaOne->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekday,
        'price' => 40000,
    ]);
    PricingRule::query()->create([
        'cinema_id' => $cinemaTwo->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekday,
        'price' => 45000,
    ]);

    $film = Film::query()->create([
        'slug' => 'scope-film',
        'title' => 'Scope Film',
        'synopsis' => 'Synopsis',
        'duration_minutes' => 100,
        'age_rating' => AgeRating::Su,
        'release_date' => '2026-12-01',
    ]);

    $showtimeOne = Showtime::query()->create([
        'cinema_id' => $cinemaOne->id,
        'studio_id' => $studioOne->id,
        'film_id' => $film->id,
        'starts_at' => '2026-12-14 06:00:00',
        'ends_at' => '2026-12-14 07:40:00',
        'price_per_seat' => 40000,
    ]);
    $showtimeTwo = Showtime::query()->create([
        'cinema_id' => $cinemaTwo->id,
        'studio_id' => $studioTwo->id,
        'film_id' => $film->id,
        'starts_at' => '2026-12-14 06:00:00',
        'ends_at' => '2026-12-14 07:40:00',
        'price_per_seat' => 45000,
    ]);

    $scopeOne = CinemaScope::cinema($cinemaOne->id);
    $scopeAll = CinemaScope::all();

    expect(Cinema::query()->forScope($scopeOne)->pluck('id')->all())->toBe([$cinemaOne->id])
        ->and(Cinema::query()->forScope($scopeAll)->count())->toBe(2)
        ->and(CinemaStaff::query()->forScope($scopeOne)->pluck('cinema_id')->all())->toBe([$cinemaOne->id])
        ->and(Studio::query()->forScope($scopeOne)->pluck('id')->all())->toBe([$studioOne->id])
        ->and(Seat::query()->forScope($scopeOne)->pluck('id')->all())->toBe([$seatOne->id])
        ->and(Seat::query()->forScope($scopeAll)->pluck('id')->all())->toContain($seatOne->id, $seatTwo->id)
        ->and(PricingRule::query()->forScope($scopeOne)->pluck('cinema_id')->all())->toBe([$cinemaOne->id])
        ->and(Showtime::query()->forScope($scopeOne)->pluck('id')->all())->toBe([$showtimeOne->id])
        ->and(Showtime::query()->forScope($scopeAll)->pluck('id')->all())->toContain($showtimeOne->id, $showtimeTwo->id);
});
