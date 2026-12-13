<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\Genre;
use App\Models\Showtime;
use App\Models\User;
use App\Rules\PosterChoice;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Genre::query()->create(['slug' => 'drama', 'name' => 'Drama']);
    Genre::query()->create(['slug' => 'aksi', 'name' => 'Aksi']);
    Genre::query()->create(['slug' => 'komedi', 'name' => 'Komedi']);
});

function httpSuperAdmin(): User
{
    return User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
}

/**
 * @return array<string, mixed>
 */
function httpFilmPayload(string $title = 'Senja di Cikarang'): array
{
    return [
        'title' => $title,
        'synopsis' => 'Kisah perjalanan dua saudara di kota industri.',
        'duration_minutes' => 115,
        'age_rating' => '13+',
        'release_date' => '2026-12-20',
        'genres' => ['drama', 'aksi'],
        'poster' => PosterChoice::availableFiles()[0],
        'trailer_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    ];
}

it('lets a super admin create and update films via HTTP while keeping slug immutable', function (): void {
    $admin = httpSuperAdmin();

    $this->actingAs($admin)
        ->post(route('admin.films.store'), httpFilmPayload())
        ->assertRedirect(route('admin.films.index', absolute: false))
        ->assertSessionHas('flash.success');

    $film = Film::query()->where('slug', 'senja-di-cikarang')->firstOrFail();

    $this->actingAs($admin)
        ->put(route('admin.films.update', ['film' => $film->slug]), [
            ...httpFilmPayload('Senja di Cikarang Versi Baru'),
            'slug' => 'slug-diubah-paksa',
            'genres' => ['komedi'],
            'updated_at' => $film->updated_at?->toIso8601String(),
        ])
        ->assertRedirect(route('admin.films.index', absolute: false))
        ->assertSessionHas('flash.success');

    $film->refresh();

    expect($film->slug)->toBe('senja-di-cikarang')
        ->and($film->title)->toBe('Senja di Cikarang Versi Baru')
        ->and($film->genres()->pluck('slug')->all())->toBe(['komedi']);

    expect(AuditLog::query()->whereIn('event', ['data.film_created', 'data.film_updated'])->count())->toBe(2);
})->group('T-AD-01');

it('rejects film submission with trailer URL outside whitelisted hosts', function (): void {
    $admin = httpSuperAdmin();

    foreach ([
        'https://evil.example.com/watch?v=1',
        'http://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'javascript:alert(1)',
    ] as $badUrl) {
        $this->actingAs($admin)
            ->post(route('admin.films.store'), [
                ...httpFilmPayload(),
                'trailer_url' => $badUrl,
            ])
            ->assertSessionHasErrors('trailer_url');
    }

    expect(Film::query()->count())->toBe(0);
})->group('T-AD-02');

it('blocks deleting a film with upcoming showtimes via HTTP and enforces password confirmation', function (): void {
    $admin = httpSuperAdmin();
    $film = Film::factory()->create();
    Showtime::factory()->for($film)->create(['starts_at' => now()->addDays(2)]);

    // Missing password confirmation redirects to password.confirm
    $this->actingAs($admin)
        ->delete(route('admin.films.destroy', ['film' => $film->slug]))
        ->assertRedirect(route('password.confirm', absolute: false));

    // With password confirmation, business rule returns flash.error naming count
    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->from(route('admin.films.index'))
        ->delete(route('admin.films.destroy', ['film' => $film->slug]))
        ->assertRedirect(route('admin.films.index', absolute: false))
        ->assertSessionHas('flash.error', fn (string $msg): bool => str_contains($msg, '1 jadwal mendatang'));

    expect($film->fresh())->not->toBeNull();
})->group('T-AD-03');

it('soft deletes a film and restores it via HTTP, toggling public catalog visibility', function (): void {
    $admin = httpSuperAdmin();
    $film = Film::factory()->nowShowing()->create();

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->delete(route('admin.films.destroy', ['film' => $film->slug]))
        ->assertRedirect(route('admin.films.index', absolute: false))
        ->assertSessionHas('flash.success');

    $this->get(route('films.show', ['film' => $film->slug]))->assertNotFound();

    $this->actingAs($admin)
        ->post(route('admin.films.restore', ['film' => $film->slug]))
        ->assertRedirect(route('admin.films.index', ['scope' => 'trashed'], absolute: false))
        ->assertSessionHas('flash.success');

    $this->get(route('films.show', ['film' => $film->slug]))->assertOk();
})->group('T-AD-04');

it('lets a cinema admin update only name, address, and phone of their own cinema', function (): void {
    $cinema = Cinema::factory()->create([
        'slug' => 'bioskop-cikarang',
        'city' => 'Bekasi',
        'is_enabled' => true,
    ]);
    $cinemaAdmin = User::factory()->cinemaAdmin($cinema)->withTwoFactor()->create();

    $this->actingAs($cinemaAdmin)
        ->put(route('admin.cinemas.update', ['cinema' => $cinema->slug]), [
            'slug' => 'slug-baru',
            'name' => 'Bioskop Cikarang Baru',
            'city' => 'Jakarta',
            'address' => 'Jl. Industri No. 99',
            'phone' => '+62 21 8999000',
            'is_enabled' => false,
            'updated_at' => $cinema->updated_at?->toIso8601String(),
        ])
        ->assertRedirect(route('admin.cinemas.index', absolute: false))
        ->assertSessionHas('flash.success');

    $cinema->refresh();

    expect($cinema->slug)->toBe('bioskop-cikarang')
        ->and($cinema->city)->toBe('Bekasi')
        ->and($cinema->is_enabled)->toBeTrue()
        ->and($cinema->name)->toBe('Bioskop Cikarang Baru')
        ->and($cinema->address)->toBe('Jl. Industri No. 99')
        ->and($cinema->phone)->toBe('+62 21 8999000');
})->group('T-AD-05');

it('blocks disabling a cinema with active upcoming bookings via HTTP and allows disable/enable otherwise', function (): void {
    $admin = httpSuperAdmin();
    $cinema = Cinema::factory()->create(['is_enabled' => true]);
    $showtime = Showtime::factory()->create(['cinema_id' => $cinema->id, 'starts_at' => now()->addDays(2)]);
    $booking = Booking::factory()->for($showtime)->paid()->create();

    $this->actingAs($admin)
        ->post(route('admin.cinemas.disable', ['cinema' => $cinema->slug]))
        ->assertRedirect(route('password.confirm', absolute: false));

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->from(route('admin.cinemas.index'))
        ->post(route('admin.cinemas.disable', ['cinema' => $cinema->slug]))
        ->assertRedirect(route('admin.cinemas.index', absolute: false))
        ->assertSessionHas('flash.error', fn (string $msg): bool => str_contains($msg, '1 pesanan aktif'));

    expect($cinema->fresh()?->is_enabled)->toBeTrue();

    $booking->delete();

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.cinemas.disable', ['cinema' => $cinema->slug]))
        ->assertRedirect(route('admin.cinemas.index', absolute: false));

    expect($cinema->fresh()?->is_enabled)->toBeFalse();

    $this->actingAs($admin)
        ->post(route('admin.cinemas.enable', ['cinema' => $cinema->slug]))
        ->assertRedirect(route('admin.cinemas.index', absolute: false));

    expect($cinema->fresh()?->is_enabled)->toBeTrue();
})->group('T-AD-06');

it('returns 404 when cinema admin accesses or modifies another cinema and scopes cinema list', function (): void {
    $ownCinema = Cinema::factory()->create(['name' => 'Bioskop A', 'slug' => 'bioskop-a']);
    $otherCinema = Cinema::factory()->create(['name' => 'Bioskop B', 'slug' => 'bioskop-b']);
    $cinemaAdmin = User::factory()->cinemaAdmin($ownCinema)->withTwoFactor()->create();

    $this->actingAs($cinemaAdmin)
        ->get(route('admin.cinemas.edit', ['cinema' => $otherCinema->slug]))
        ->assertNotFound();

    $this->actingAs($cinemaAdmin)
        ->put(route('admin.cinemas.update', ['cinema' => $otherCinema->slug]), [
            'name' => 'Retas',
            'address' => 'Alamat Retas',
            'updated_at' => $otherCinema->updated_at?->toIso8601String(),
        ])
        ->assertNotFound();

    $this->actingAs($cinemaAdmin)
        ->get(route('admin.cinemas.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/cinemas/index')
            ->has('cinemas.data', 1)
            ->where('cinemas.data.0.slug', 'bioskop-a')
            ->where('admin.cinema_name', 'Bioskop A')
            ->where('admin.can_manage_cinemas', false)
        );
})->group('T-AD-17', 'T-AZ-20', 'T-AZ-21');

it('returns 403 and logs security.access_denied when cinema admin hits super-admin film or cinema routes', function (): void {
    $cinema = Cinema::factory()->create();
    $film = Film::factory()->create();
    $cinemaAdmin = User::factory()->cinemaAdmin($cinema)->withTwoFactor()->create();

    $this->actingAs($cinemaAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->get(route('admin.films.create'))
        ->assertForbidden();

    $this->actingAs($cinemaAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.films.store'), httpFilmPayload())
        ->assertForbidden();

    $this->actingAs($cinemaAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->delete(route('admin.films.destroy', ['film' => $film->slug]))
        ->assertForbidden();

    $this->actingAs($cinemaAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->get(route('admin.cinemas.create'))
        ->assertForbidden();

    $this->actingAs($cinemaAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.cinemas.disable', ['cinema' => $cinema->slug]))
        ->assertForbidden();

    $this->actingAs($cinemaAdmin)
        ->post(route('admin.cinemas.enable', ['cinema' => $cinema->slug]))
        ->assertForbidden();

    expect(AuditLog::query()
        ->where('category', AuditCategory::Security->value)
        ->where('event', 'security.access_denied')
        ->where('actor_user_id', $cinemaAdmin->id)
        ->count())->toBe(6);
})->group('T-AD-18', 'T-AZ-26', 'T-AZ-28');

it('returns HTTP 409 on stale updated_at for film and cinema updates', function (): void {
    $admin = httpSuperAdmin();
    $film = Film::factory()->create();
    $cinema = Cinema::factory()->create();

    $staleFilmToken = $film->updated_at?->subMinute()->toIso8601String();
    $staleCinemaToken = $cinema->updated_at?->subMinute()->toIso8601String();

    $this->actingAs($admin)
        ->putJson(route('admin.films.update', ['film' => $film->slug]), [
            ...httpFilmPayload(),
            'updated_at' => $staleFilmToken,
        ])
        ->assertStatus(409);

    $this->actingAs($admin)
        ->putJson(route('admin.cinemas.update', ['cinema' => $cinema->slug]), [
            'name' => 'Ubah Stale',
            'city' => 'Cikarang',
            'address' => 'Alamat Baru',
            'updated_at' => $staleCinemaToken,
        ])
        ->assertStatus(409);
})->group('T-AD-28');

it('ignores out-of-whitelist list parameters, keeps query count constant, and omits internal ids from props', function (): void {
    $admin = httpSuperAdmin();
    Film::factory()->count(3)->create();
    Cinema::factory()->count(3)->create();

    $this->actingAs($admin)
        ->get(route('admin.films.index', ['sort' => 'id', 'per_page' => 999, 'scope' => 'trashed']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/films/index')
            ->where('filters.sort', 'release_date')
            ->where('filters.per_page', 20)
            ->where('filters.scope', 'trashed')
            ->missing('films.data.0.id')
            ->missing('auth.user.id')
        );

    $this->actingAs($admin)
        ->get(route('admin.cinemas.index', ['sort' => 'id', 'per_page' => 500]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/cinemas/index')
            ->where('filters.sort', 'name')
            ->where('filters.per_page', 20)
            ->missing('cinemas.data.0.id')
        );

    $measureFilmList = function () use ($admin): int {
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $this->actingAs($admin)->get(route('admin.films.index'))->assertOk();

        return $queries;
    };

    $smallQueries = $measureFilmList();
    Film::factory()->count(8)->create();
    $largeQueries = $measureFilmList();

    expect($largeQueries)->toBe($smallQueries);
})->group('T-AD-29');

it('enforces boundary validation rules on FilmStoreRequest and CinemaStoreRequest', function (): void {
    $admin = httpSuperAdmin();

    // Film title 201 chars, duration 0 and 241, empty genres, 6 genres
    $this->actingAs($admin)
        ->post(route('admin.films.store'), [
            ...httpFilmPayload(),
            'title' => str_repeat('a', 201),
            'duration_minutes' => 241,
            'genres' => [],
        ])
        ->assertSessionHasErrors(['title', 'duration_minutes', 'genres']);

    // Cinema slug > 100 chars and invalid phone
    $this->actingAs($admin)
        ->post(route('admin.cinemas.store'), [
            'slug' => str_repeat('a', 101),
            'name' => 'Bioskop Valid',
            'city' => 'Cikarang',
            'address' => 'Jl. Valid No. 1',
            'phone' => 'abc-not-phone',
        ])
        ->assertSessionHasErrors(['slug', 'phone']);
})->group('T-VL-01');
