<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\CinemaStaff;
use App\Models\Film;
use App\Models\Genre;
use App\Models\PaymentAttempt;
use App\Models\PricingRule;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\TicketValidation;
use App\Models\User;
use App\Pricing\PriceCalculator;
use Database\Seeders\CinemaSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoCustomerSeeder;
use Database\Seeders\DemoHistorySeeder;
use Database\Seeders\DemoStaffSeeder;
use Database\Seeders\FilmSeeder;
use Database\Seeders\GenreSeeder;
use Database\Seeders\ShowtimeSeeder;
use Illuminate\Support\Facades\Hash;

it('seeds 3 cinemas, 10 studios, accurate seat layouts, 12 films with local posters, 9 genres, and demo accounts', function (): void {
    config()->set('richie_cinema.demo.account_password', 'DemoPassw0rd!2026');

    $this->seed(DatabaseSeeder::class);

    expect(Genre::query()->count())->toBe(9)
        ->and(Film::query()->count())->toBe(12)
        ->and(Cinema::query()->count())->toBe(3)
        ->and(Studio::query()->count())->toBe(10)
        ->and(PricingRule::query()->count())->toBe(12)
        ->and(Seat::query()->count())->toBe((7 * 96) + (2 * 48) + 140);

    $todayWib = now('Asia/Jakarta')->toDateString();
    $nowShowingCount = Film::query()->whereDate('release_date', '<=', $todayWib)->count();
    $comingSoonCount = Film::query()->whereDate('release_date', '>', $todayWib)->count();

    expect($nowShowingCount)->toBe(10)
        ->and($comingSoonCount)->toBe(2);

    Film::query()->get()->each(function (Film $film): void {
        expect($film->poster_path)->toStartWith('/images/posters/')
            ->and(is_file(public_path(ltrim((string) $film->poster_path, '/'))))->toBeTrue()
            ->and($film->duration_minutes)->toBeLessThanOrEqual(150);
    });

    $superAdmin = User::query()->where('email', 'superadmin@richie-cinema.example')->firstOrFail();
    $customer1 = User::query()->where('email', 'customer1@richie-cinema.example')->firstOrFail();
    $unverified = User::query()->where('email', 'customer.unverified@richie-cinema.example')->firstOrFail();
    $locked = User::query()->where('email', 'customer.locked@richie-cinema.example')->firstOrFail();

    expect(User::query()->where('role', UserRole::SuperAdmin->value)->count())->toBe(1)
        ->and(User::query()->where('role', UserRole::CinemaAdmin->value)->count())->toBe(3)
        ->and(User::query()->where('role', UserRole::Validator->value)->count())->toBe(3)
        ->and(CinemaStaff::query()->count())->toBe(6)
        ->and($superAdmin->two_factor_confirmed_at)->toBeNull()
        ->and(Hash::check('DemoPassw0rd!2026', (string) $superAdmin->password))->toBeTrue()
        ->and($customer1->email_verified_at)->not->toBeNull()
        ->and($unverified->email_verified_at)->toBeNull()
        ->and($locked->locked_at)->not->toBeNull();
})->group('SD-01');

it('is idempotent when seeders including DemoHistorySeeder are run twice', function (): void {
    config()->set('richie_cinema.demo.account_password', 'DemoPassw0rd!2026');

    $this->seed(DatabaseSeeder::class);
    $this->seed(DemoHistorySeeder::class);

    $firstCounts = [
        'genres' => Genre::query()->count(),
        'films' => Film::query()->count(),
        'cinemas' => Cinema::query()->count(),
        'studios' => Studio::query()->count(),
        'seats' => Seat::query()->count(),
        'pricing_rules' => PricingRule::query()->count(),
        'showtimes' => Showtime::query()->count(),
        'users' => User::query()->count(),
        'cinema_staff' => CinemaStaff::query()->count(),
        'bookings' => Booking::query()->count(),
        'payment_attempts' => PaymentAttempt::query()->count(),
        'tickets' => Ticket::query()->count(),
        'ticket_validations' => TicketValidation::query()->count(),
    ];

    $softDeletedFilm = Film::query()->firstOrFail();
    $softDeletedFilm->delete();
    expect($softDeletedFilm->fresh()?->trashed())->toBeTrue();

    $this->seed(DatabaseSeeder::class);
    $this->seed(DemoHistorySeeder::class);

    $secondCounts = [
        'genres' => Genre::query()->count(),
        'films' => Film::query()->count(),
        'cinemas' => Cinema::query()->count(),
        'studios' => Studio::query()->count(),
        'seats' => Seat::query()->count(),
        'pricing_rules' => PricingRule::query()->count(),
        'showtimes' => Showtime::query()->count(),
        'users' => User::query()->count(),
        'cinema_staff' => CinemaStaff::query()->count(),
        'bookings' => Booking::query()->count(),
        'payment_attempts' => PaymentAttempt::query()->count(),
        'tickets' => Ticket::query()->count(),
        'ticket_validations' => TicketValidation::query()->count(),
    ];

    expect($secondCounts)->toBe($firstCounts)
        ->and($softDeletedFilm->fresh()?->trashed())->toBeFalse();
})->group('SD-02');

it('generates non-overlapping showtimes respecting the 15-minute cleaning gap', function (): void {
    config()->set('richie_cinema.demo.account_password', 'DemoPassw0rd!2026');

    $this->seed([
        GenreSeeder::class,
        FilmSeeder::class,
        CinemaSeeder::class,
        ShowtimeSeeder::class,
    ]);

    $gapMinutes = (int) config('richie_cinema.showtime_cleaning_gap_minutes', 15);
    $studios = Studio::query()->with(['showtimes' => static fn ($q) => $q->orderBy('starts_at')])->get();

    foreach ($studios as $studio) {
        $previousEnd = null;

        foreach ($studio->showtimes as $showtime) {
            if ($previousEnd !== null) {
                expect($showtime->starts_at->greaterThanOrEqualTo($previousEnd->addMinutes($gapMinutes)))->toBeTrue();
            }

            $previousEnd = $showtime->ends_at;
        }
    }
})->group('SD-03');

it('matches each seeded showtime price_per_seat with pricing_rules for studio type and WIB day type', function (): void {
    config()->set('richie_cinema.demo.account_password', 'DemoPassw0rd!2026');

    $this->seed([
        GenreSeeder::class,
        FilmSeeder::class,
        CinemaSeeder::class,
        ShowtimeSeeder::class,
    ]);

    $calculator = new PriceCalculator;
    $showtimes = Showtime::query()->with('studio')->get();

    expect($showtimes)->not->toBeEmpty();

    foreach ($showtimes as $showtime) {
        /** @var Studio $studio */
        $studio = $showtime->studio;
        expect($showtime->price_per_seat)->toBe($calculator->calculate($studio, $showtime->starts_at));
    }
})->group('SD-04');

it('never seeds staff accounts when APP_ENV is production', function (): void {
    config()->set('richie_cinema.demo.account_password', 'DemoPassw0rd!2026');
    config()->set('richie_cinema.demo.mode', true);
    config()->set('richie_cinema.ticket.token_key', str_repeat('b', 64));

    $previousEnv = (string) app()->environment();
    app()->detectEnvironment(static fn (): string => 'production');

    try {
        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();
        $this->artisan('db:seed', ['--class' => DemoStaffSeeder::class, '--force' => true])->assertSuccessful();
    } finally {
        app()->detectEnvironment(static fn (): string => $previousEnv);
    }

    expect(User::query()->whereIn('role', [
        UserRole::SuperAdmin->value,
        UserRole::CinemaAdmin->value,
        UserRole::Validator->value,
    ])->count())->toBe(0)
        ->and(CinemaStaff::query()->count())->toBe(0)
        ->and(User::query()->where('role', UserRole::Customer->value)->count())->toBe(3);
})->group('SD-05');

it('stops with a clear error when DEMO_ACCOUNT_PASSWORD is empty or shorter than 12 chars', function (): void {
    config()->set('richie_cinema.demo.account_password', '');

    expect(fn () => $this->seed(DemoCustomerSeeder::class))
        ->toThrow(RuntimeException::class, 'DEMO_ACCOUNT_PASSWORD');

    expect(fn () => $this->seed(DemoStaffSeeder::class))
        ->toThrow(RuntimeException::class, 'DEMO_ACCOUNT_PASSWORD');

    config()->set('richie_cinema.demo.account_password', 'short-11-ch');

    expect(fn () => $this->seed(DemoCustomerSeeder::class))
        ->toThrow(RuntimeException::class, 'minimal 12 karakter');
})->group('SD-06');

it('passes richie:check-integrity with zero findings after DemoHistorySeeder in local and demo modes', function (): void {
    config()->set('richie_cinema.demo.account_password', 'DemoPassw0rd!2026');

    $this->seed(DatabaseSeeder::class);
    $this->seed(DemoHistorySeeder::class);

    expect(Booking::query()->count())->toBeGreaterThanOrEqual(720)
        ->and(Ticket::query()->count())->toBeGreaterThanOrEqual(720)
        ->and(TicketValidation::query()->count())->toBe(Ticket::query()->count());

    $this->artisan('richie:check-integrity')
        ->expectsOutputToContain('IC-01: 0 temuan')
        ->expectsOutputToContain('IC-05: 0 temuan')
        ->assertSuccessful();
})->group('SD-07');

it('keeps history tickets valid and passes integrity check when no staff exist in demo mode', function (): void {
    config()->set('richie_cinema.demo.account_password', 'DemoPassw0rd!2026');
    config()->set('richie_cinema.demo.mode', true);
    config()->set('richie_cinema.ticket.token_key', str_repeat('b', 64));

    $previousEnv = (string) app()->environment();
    app()->detectEnvironment(static fn (): string => 'production');

    try {
        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();
        $this->artisan('db:seed', ['--class' => DemoHistorySeeder::class, '--force' => true])->assertSuccessful();
    } finally {
        app()->detectEnvironment(static fn (): string => $previousEnv);
    }

    expect(Booking::query()->count())->toBeGreaterThanOrEqual(720)
        ->and(Ticket::query()->count())->toBeGreaterThanOrEqual(720)
        ->and(TicketValidation::query()->count())->toBe(0);

    $this->artisan('richie:check-integrity')
        ->expectsOutputToContain('IC-01: 0 temuan')
        ->expectsOutputToContain('IC-05: 0 temuan')
        ->assertSuccessful();
})->group('SD-07');
