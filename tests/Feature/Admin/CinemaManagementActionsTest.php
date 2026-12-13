<?php

declare(strict_types=1);

use App\Actions\Admin\CreateCinema;
use App\Actions\Admin\DisableCinema;
use App\Actions\Admin\EnableCinema;
use App\Actions\Admin\ListAdminCinemas;
use App\Actions\Admin\UpdateCinema;
use App\Authorization\CinemaScope;
use App\Enums\UserRole;
use App\Exceptions\AdminRuleViolation;
use App\Exceptions\StaleModelException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\Showtime;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * @return array<string, mixed>
 */
function b5CinemaPayload(): array
{
    return [
        'slug' => 'bioskop-baru-cikarang',
        'name' => 'Bioskop Baru',
        'city' => 'Cikarang',
        'address' => 'Jl. Contoh No. 1',
        'phone' => '+62 21 5551234',
    ];
}

it('creates a cinema and audits it with the cinema id', function (): void {
    $actor = User::factory()->withRole(UserRole::SuperAdmin)->create();

    $cinema = app(CreateCinema::class)->handle($actor, b5CinemaPayload(), Request::create('/'));

    expect($cinema->slug)->toBe('bioskop-baru-cikarang')
        ->and($cinema->is_enabled)->toBeTrue();

    $audit = AuditLog::query()->where('event', 'data.cinema_created')->firstOrFail();

    expect($audit->cinema_id)->toBe($cinema->id)
        ->and($audit->metadata['after']['cinema_name'] ?? null)->toBe('Bioskop Baru');
})->group('T-AD-06');

it('lets a super admin change every field except the slug', function (): void {
    $actor = User::factory()->withRole(UserRole::SuperAdmin)->create();
    $cinema = Cinema::factory()->create(['slug' => 'tetap-ini', 'city' => 'Cikarang']);

    $this->travel(5)->seconds();

    $updated = app(UpdateCinema::class)->handle($actor, $cinema, [
        'slug' => 'diabaikan',
        'name' => 'Nama Baru',
        'city' => 'Bekasi',
        'address' => 'Alamat Baru 2',
        'phone' => null,
        'updated_at' => $cinema->updated_at?->toIso8601String(),
    ], Request::create('/'));

    expect($updated->slug)->toBe('tetap-ini')
        ->and($updated->city)->toBe('Bekasi')
        ->and($updated->phone)->toBeNull();

    $audit = AuditLog::query()->where('event', 'data.cinema_updated')->firstOrFail();

    expect(array_keys($audit->metadata['after']))->toEqualCanonicalizing(['cinema_name', 'city', 'address', 'phone']);
})->group('T-AD-05');

it('limits a cinema admin to name, address, and phone of their own cinema', function (): void {
    $cinema = Cinema::factory()->create(['city' => 'Cikarang', 'slug' => 'milik-saya']);
    $actor = User::factory()->cinemaAdmin($cinema)->create();

    $this->travel(5)->seconds();

    $updated = app(UpdateCinema::class)->handle($actor, $cinema, [
        'name' => 'Nama Dari Admin Bioskop',
        'city' => 'Jakarta',
        'address' => 'Alamat Dari Admin Bioskop',
        'phone' => '021 5551234',
        'updated_at' => $cinema->updated_at?->toIso8601String(),
    ], Request::create('/'));

    expect($updated->name)->toBe('Nama Dari Admin Bioskop')
        ->and($updated->city)->toBe('Cikarang')
        ->and($updated->slug)->toBe('milik-saya');
})->group('T-AD-05');

it('rejects a cinema update with a stale updated_at', function (): void {
    $actor = User::factory()->withRole(UserRole::SuperAdmin)->create();
    $cinema = Cinema::factory()->create();
    $staleToken = $cinema->updated_at?->toIso8601String();

    $this->travel(5)->seconds();
    $payload = ['name' => 'Pertama', 'city' => 'A', 'address' => 'B', 'phone' => null, 'updated_at' => $staleToken];
    app(UpdateCinema::class)->handle($actor, $cinema, $payload, Request::create('/'));

    $this->travel(5)->seconds();

    expect(fn () => app(UpdateCinema::class)->handle($actor, $cinema, [...$payload, 'name' => 'Kedua'], Request::create('/')))
        ->toThrow(StaleModelException::class);
})->group('T-AD-28');

it('refuses to disable a cinema with active upcoming bookings and allows it otherwise', function (): void {
    $actor = User::factory()->withRole(UserRole::SuperAdmin)->create();
    $cinema = Cinema::factory()->create();
    $showtime = Showtime::factory()->create(['cinema_id' => $cinema->id, 'starts_at' => now()->addDays(2)]);
    $booking = Booking::factory()->for($showtime)->create();

    try {
        app(DisableCinema::class)->handle($actor, $cinema, Request::create('/'));
        $this->fail('Expected AdminRuleViolation was not thrown.');
    } catch (AdminRuleViolation $exception) {
        expect($exception->getMessage())->toContain('1 pesanan aktif');
    }

    expect($cinema->fresh()?->is_enabled)->toBeTrue();

    $booking->delete();

    $paidShowtime = Showtime::factory()->create(['cinema_id' => $cinema->id, 'starts_at' => now()->addDays(3)]);
    $paidBooking = Booking::factory()->for($paidShowtime)->paid()->create();

    expect(fn () => app(DisableCinema::class)->handle($actor, $cinema, Request::create('/')))
        ->toThrow(AdminRuleViolation::class);

    $paidBooking->delete();

    $pastShowtime = Showtime::factory()->create(['cinema_id' => $cinema->id, 'starts_at' => now()->subDays(2)]);
    Booking::factory()->for($pastShowtime)->paid()->create();

    app(DisableCinema::class)->handle($actor, $cinema, Request::create('/'));
    expect($cinema->fresh()?->is_enabled)->toBeFalse();

    app(EnableCinema::class)->handle($actor, $cinema, Request::create('/'));
    expect($cinema->fresh()?->is_enabled)->toBeTrue()
        ->and(AuditLog::query()->whereIn('event', ['data.cinema_disabled', 'data.cinema_enabled'])->count())->toBe(2);
})->group('T-AD-06');

it('lists only the scoped cinema for a cinema admin and all cinemas for a super admin', function (): void {
    $own = Cinema::factory()->create(['name' => 'Milik Saya']);
    Cinema::factory()->create(['name' => 'Milik Lain']);
    Cinema::factory()->create(['name' => '50% Murah']);

    $params = ['q' => null, 'page' => 1, 'per_page' => 10, 'sort' => 'name', 'direction' => 'asc'];
    $names = static fn (array $result): array => array_column($result['cinemas']['data'], 'name');

    $scoped = app(ListAdminCinemas::class)->handle(CinemaScope::cinema($own->id), $params);
    $all = app(ListAdminCinemas::class)->handle(CinemaScope::all(), $params);
    $search = app(ListAdminCinemas::class)->handle(CinemaScope::all(), [...$params, 'q' => '50%']);

    expect($names($scoped))->toBe(['Milik Saya'])
        ->and($names($all))->toHaveCount(3)
        ->and($names($search))->toBe(['50% Murah']);
})->group('T-AZ-21');
