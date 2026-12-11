<?php

declare(strict_types=1);

use App\Authorization\CinemaScope;
use App\Authorization\MissingCinemaAssignment;
use App\Authorization\ScopedFinder;
use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

it('applies CinemaScope and ScopesToCinema query scope across real records', function (): void {
    $now = now();
    $cinemaTenId = DB::table('cinemas')->insertGetId([
        'slug' => 'scope-cinema-10',
        'name' => 'Scope Cinema 10',
        'city' => 'Cikarang',
        'address' => 'Jl. Scope 10',
        'is_enabled' => true,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $cinemaTwentyId = DB::table('cinemas')->insertGetId([
        'slug' => 'scope-cinema-20',
        'name' => 'Scope Cinema 20',
        'city' => 'Cikarang',
        'address' => 'Jl. Scope 20',
        'is_enabled' => true,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $cinemaTenLog = AuditLog::query()->create([
        'occurred_at' => $now,
        'category' => AuditCategory::Data,
        'event' => 'data.cinema_ten_event',
        'cinema_id' => $cinemaTenId,
    ]);

    $cinemaTwentyLog = AuditLog::query()->create([
        'occurred_at' => $now,
        'category' => AuditCategory::Data,
        'event' => 'data.cinema_twenty_event',
        'cinema_id' => $cinemaTwentyId,
    ]);

    $allIds = AuditLog::query()
        ->forScope(CinemaScope::all())
        ->pluck('id')
        ->all();

    $cinemaTenIds = AuditLog::query()
        ->forScope(CinemaScope::cinema($cinemaTenId))
        ->pluck('id')
        ->all();

    $orGroupedIds = AuditLog::query()
        ->where('event', 'data.cinema_twenty_event')
        ->orWhere('event', 'data.cinema_ten_event')
        ->forScope(CinemaScope::cinema($cinemaTenId))
        ->pluck('id')
        ->all();

    $scopedAuditLogModel = new class extends AuditLog
    {
        protected $table = 'audit_logs';

        protected static function booted(): void
        {
            self::addGlobalScope('non_empty_event', function (Builder $builder): void {
                $builder->whereNotNull('event');
            });
        }
    };

    $orGroupedWithGlobalScopeIds = $scopedAuditLogModel::query()
        ->where('event', 'data.cinema_twenty_event')
        ->orWhere('event', 'data.cinema_ten_event')
        ->forScope(CinemaScope::cinema($cinemaTenId))
        ->pluck('id')
        ->all();

    expect($allIds)->toContain($cinemaTenLog->id, $cinemaTwentyLog->id)
        ->and($cinemaTenIds)->toBe([$cinemaTenLog->id])
        ->and($orGroupedIds)->toBe([$cinemaTenLog->id])
        ->and($orGroupedWithGlobalScopeIds)->toBe([$cinemaTenLog->id]);

    $finder = app(ScopedFinder::class);

    expect($finder->auditLog(CinemaScope::all(), $cinemaTwentyLog->id)->id)->toBe($cinemaTwentyLog->id)
        ->and($finder->auditLog(CinemaScope::cinema($cinemaTenId), $cinemaTenLog->id)->id)->toBe($cinemaTenLog->id);

    expect(fn (): AuditLog => $finder->auditLog(CinemaScope::cinema($cinemaTenId), $cinemaTwentyLog->id))
        ->toThrow(ModelNotFoundException::class);
})->group('T-AZ-27');

it('finds models by ulid within scope and fails closed with 404 on malformed or empty identifiers', function (): void {
    $user = User::factory()->create();
    $finder = app(ScopedFinder::class);

    expect($finder->findByUlid(User::class, CinemaScope::all(), $user->ulid)->id)->toBe($user->id);

    expect(fn (): User => $finder->findByUlid(User::class, CinemaScope::all(), 'not-a-valid-ulid'))
        ->toThrow(ModelNotFoundException::class);

    expect(fn (): User => $finder->findBySlug(User::class, CinemaScope::all(), '   '))
        ->toThrow(ModelNotFoundException::class);
});

it('fails closed with 403 when staff without cinema assignment resolves scope and logs admin access denial', function (): void {
    Route::middleware(['web', 'auth', 'role:cinema_admin,super_admin'])
        ->get('/admin/_test-scope', function (Request $request): string {
            $user = $request->user();
            assert($user instanceof User);
            CinemaScope::for($user);

            return 'ok';
        })
        ->name('admin.test-scope');

    Route::middleware(['web', 'auth', 'role:validator'])
        ->get('/validator/_test-scope', function (Request $request): string {
            $user = $request->user();
            assert($user instanceof User);
            CinemaScope::for($user);

            return 'ok';
        })
        ->name('validator.test-scope');

    $unassignedAdmin = User::factory()->withRole(UserRole::CinemaAdmin)->withTwoFactor()->create();
    $unassignedValidator = User::factory()->withRole(UserRole::Validator)->create();

    expect((new MissingCinemaAssignment)->getStatusCode())->toBe(403);

    $this->actingAs($unassignedAdmin)
        ->get('/admin/_test-scope')
        ->assertForbidden();

    $this->actingAs($unassignedAdmin)
        ->getJson('/admin/_test-scope')
        ->assertForbidden();

    $this->actingAs($unassignedValidator)
        ->get('/validator/_test-scope')
        ->assertForbidden();

    $this->actingAs($unassignedValidator)
        ->getJson('/validator/_test-scope')
        ->assertForbidden();

    expect(AuditLog::query()
        ->where('event', 'security.access_denied')
        ->where('actor_user_id', $unassignedAdmin->id)
        ->count())->toBe(2);

    expect(AuditLog::query()
        ->where('event', 'security.access_denied')
        ->where('actor_user_id', $unassignedValidator->id)
        ->exists())->toBeFalse();
})->group('T-AZ-22', 'T-AZ-28');

it('logs security.access_denied exactly once for admin role denial and authorization exceptions, never for 404', function (): void {
    Route::middleware(['web', 'auth', 'role:cinema_admin,super_admin'])
        ->get('/admin/_test-policy-deny', function (): never {
            throw new AuthorizationException('Ditolak oleh policy.');
        })
        ->name('admin.test-policy-deny');

    Route::middleware(['web', 'auth', 'role:cinema_admin,super_admin'])
        ->get('/admin/_test-not-found/{id}', function (int $id): never {
            app(ScopedFinder::class)->auditLog(CinemaScope::cinema(999), $id);
        })
        ->name('admin.test-not-found');

    $customer = User::factory()->create();
    $targetAdmin = User::factory()->withRole(UserRole::CinemaAdmin)->withTwoFactor()->create();
    $cinemaAdmin = User::factory()->withRole(UserRole::CinemaAdmin)->withTwoFactor()->create();
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();

    $now = now();
    $otherCinemaId = DB::table('cinemas')->insertGetId([
        'slug' => 'other-cinema-123',
        'name' => 'Other Cinema 123',
        'city' => 'Cikarang',
        'address' => 'Jl. Other 123',
        'is_enabled' => true,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $otherCinemaLog = AuditLog::query()->create([
        'occurred_at' => $now,
        'category' => AuditCategory::Data,
        'event' => 'data.other_cinema',
        'cinema_id' => $otherCinemaId,
    ]);

    $this->actingAs($customer)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.staff.reset-2fa', ['user' => $targetAdmin->ulid]))
        ->assertForbidden();

    expect(AuditLog::query()
        ->where('event', 'security.access_denied')
        ->where('actor_user_id', $customer->id)
        ->count())->toBe(1);

    $this->actingAs($cinemaAdmin)
        ->get('/admin/_test-policy-deny')
        ->assertForbidden();

    expect(AuditLog::query()
        ->where('event', 'security.access_denied')
        ->where('actor_user_id', $cinemaAdmin->id)
        ->count())->toBe(1);

    $this->actingAs($superAdmin)
        ->get('/admin/_test-not-found/'.$otherCinemaLog->id)
        ->assertNotFound();

    expect(AuditLog::query()
        ->where('event', 'security.access_denied')
        ->where('actor_user_id', $superAdmin->id)
        ->exists())->toBeFalse();
})->group('T-AZ-28');

it('enforces payment simulation flag in EnsureSimulationEnabled middleware', function (): void {
    Route::middleware(['web', 'simulation.enabled'])
        ->get('/_test-simulation', fn (): string => 'simulation-ok')
        ->name('test.simulation');

    config(['richie_cinema.payment.simulation' => false]);

    $this->get('/_test-simulation')
        ->assertStatus(503);

    $this->getJson('/_test-simulation')
        ->assertStatus(503)
        ->assertJson([
            'message' => 'Mode simulasi pembayaran sedang tidak aktif.',
        ]);

    config(['richie_cinema.payment.simulation' => null]);

    $this->get('/_test-simulation')
        ->assertStatus(503);

    config(['richie_cinema.payment.simulation' => true]);

    $this->get('/_test-simulation')
        ->assertOk()
        ->assertSee('simulation-ok');
});
