<?php

declare(strict_types=1);

use App\Actions\Auth\RevokeUserSessions;
use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\CinemaStaff;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use App\Support\StaffInvitationUrl;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Cache::flush();
});

function b8SuperAdmin(): User
{
    return User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
}

it('creates a staff account via HTTP requiring password confirmation, queues invitation, and rate limits resends', function (): void {
    Notification::fake();

    $superAdmin = b8SuperAdmin();
    $cinema = Cinema::factory()->create();

    // Without password confirm -> redirected to password.confirm
    $this->actingAs($superAdmin)
        ->post(route('admin.staff.store'), [
            'name' => 'Budi Staf',
            'email' => 'budi.staf@example.com',
            'role' => UserRole::CinemaAdmin->value,
            'cinema' => $cinema->slug,
        ])
        ->assertRedirect(route('password.confirm'));

    // With password confirm -> creates without password and queues invitation
    $response = $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.staff.store'), [
            'name' => 'Budi  Staf',
            'email' => 'BUDI.STAF@EXAMPLE.COM',
            'role' => UserRole::CinemaAdmin->value,
            'cinema' => $cinema->slug,
        ]);

    $created = User::query()->where('email', 'budi.staf@example.com')->firstOrFail();

    $response->assertRedirect(route('admin.staff.show', ['user' => $created->ulid], absolute: false))
        ->assertSessionHas('flash.success');

    expect($created->name)->toBe('Budi Staf')
        ->and($created->password)->toBeNull()
        ->and($created->hasUsablePassword())->toBeFalse()
        ->and(CinemaStaff::query()->where('user_id', $created->id)->value('cinema_id'))->toBe($cinema->id);

    Notification::assertSentTo($created, StaffInvitationNotification::class, static fn (StaffInvitationNotification $n): bool => $n instanceof ShouldQueue);

    // Rate limit on resend invitation (5/min)
    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($superAdmin)
            ->post(route('admin.staff.invitation', ['user' => $created->ulid]))
            ->assertRedirect();
    }

    $this->actingAs($superAdmin)
        ->post(route('admin.staff.invitation', ['user' => $created->ulid]))
        ->assertTooManyRequests();
})->group('T-AD-21');

it('forces newly invited admin to set up 2FA on first login and blocks admin routes until enabled', function (): void {
    Notification::fake();

    $superAdmin = b8SuperAdmin();
    $cinema = Cinema::factory()->create();

    $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.staff.store'), [
            'name' => 'Dina Admin',
            'email' => 'dina.admin@example.com',
            'role' => UserRole::CinemaAdmin->value,
            'cinema' => $cinema->slug,
        ])
        ->assertRedirect();

    $invited = User::query()->where('email', 'dina.admin@example.com')->firstOrFail();
    $signedUrl = app(StaffInvitationUrl::class)->generate($invited);

    $this->post(route('logout'));

    $this->post($signedUrl, [
        'password' => 'langit sore cikarang indah',
        'password_confirmation' => 'langit sore cikarang indah',
    ])->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email' => $invited->email,
        'password' => 'langit sore cikarang indah',
    ])->assertRedirect(route('settings.two-factor.show', absolute: false));

    $this->get(route('admin.dashboard'))->assertRedirect(route('settings.two-factor.show'));
    $this->get(route('admin.audit-logs.index'))->assertRedirect(route('settings.two-factor.show'));
    $this->get(route('admin.showtimes.index'))->assertRedirect(route('settings.two-factor.show'));
})->group('T-AD-22', 'T-AD-31');

it('requires password confirmation only when changing staff role or cinema, logs audit, and revokes target session', function (): void {
    $superAdmin = b8SuperAdmin();
    $cinemaA = Cinema::factory()->create(['slug' => 'bioskop-a']);
    $cinemaB = Cinema::factory()->create(['slug' => 'bioskop-b']);
    $target = User::factory()->cinemaAdmin($cinemaA)->withTwoFactor()->create(['name' => 'Staff Awal']);

    // Name-only edit does NOT require password.confirm
    $this->actingAs($superAdmin)
        ->put(route('admin.staff.update', ['user' => $target->ulid]), [
            'name' => 'Staff Diubah',
            'role' => UserRole::CinemaAdmin->value,
            'cinema' => $cinemaA->slug,
            'updated_at' => $target->updated_at?->toIso8601String(),
        ])
        ->assertRedirect(route('admin.staff.show', ['user' => $target->ulid], absolute: false));

    expect($target->fresh()?->name)->toBe('Staff Diubah')
        ->and(RevokeUserSessions::invalidatedAtMs($target->id))->toBeNull();

    // Role change without password.confirm redirects to password.confirm
    $target->refresh();
    $this->actingAs($superAdmin)
        ->put(route('admin.staff.update', ['user' => $target->ulid]), [
            'name' => 'Staff Diubah',
            'role' => UserRole::Validator->value,
            'cinema' => $cinemaA->slug,
            'updated_at' => $target->updated_at?->toIso8601String(),
        ])
        ->assertRedirect(route('password.confirm'));

    // Cinema change with password.confirm succeeds, logs auth.role_changed, revokes session
    $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->put(route('admin.staff.update', ['user' => $target->ulid]), [
            'name' => 'Staff Diubah',
            'role' => UserRole::Validator->value,
            'cinema' => $cinemaB->slug,
            'updated_at' => $target->updated_at?->toIso8601String(),
        ])
        ->assertRedirect(route('admin.staff.show', ['user' => $target->ulid], absolute: false));

    expect($target->fresh()?->role)->toBe(UserRole::Validator)
        ->and(RevokeUserSessions::invalidatedAtMs($target->id))->not->toBeNull()
        ->and(AuditLog::query()->where('event', 'auth.role_changed')->where('subject_id', $target->id)->exists())->toBeTrue();
})->group('T-AD-23');

it('locks a logged-in account and forces logout on the next request, then unlocks cleanly', function (): void {
    $superAdmin = b8SuperAdmin();
    $cinema = Cinema::factory()->create();
    $target = User::factory()->cinemaAdmin($cinema)->withTwoFactor()->create();

    $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.staff.lock', ['user' => $target->ulid]), [
            'reason' => 'Perangkat staf hilang',
        ])
        ->assertRedirect(route('admin.staff.show', ['user' => $target->ulid], absolute: false));

    $target->refresh();
    expect($target->locked_at)->not->toBeNull();

    $this->actingAs($target)
        ->get(route('admin.dashboard'))
        ->assertRedirect(route('login'));
    $this->assertGuest();

    $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.staff.unlock', ['user' => $target->ulid]), [
            'reason' => 'Perangkat sudah diganti',
        ])
        ->assertRedirect(route('admin.staff.show', ['user' => $target->ulid], absolute: false));

    $target->refresh();
    expect($target->locked_at)->toBeNull();

    $this->actingAs($target)
        ->get(route('admin.dashboard'))
        ->assertOk();
})->group('T-AD-24');

it('forbids self-lock, self-update, and locking or demoting the last active super admin via HTTP', function (): void {
    $superAdmin = b8SuperAdmin();
    $cinema = Cinema::factory()->create();

    $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.staff.lock', ['user' => $superAdmin->ulid]), [
            'reason' => 'Uji kunci diri sendiri',
        ])
        ->assertForbidden();

    $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->put(route('admin.staff.update', ['user' => $superAdmin->ulid]), [
            'name' => 'Ubah Diri',
            'role' => UserRole::CinemaAdmin->value,
            'cinema' => $cinema->slug,
            'updated_at' => $superAdmin->updated_at?->toIso8601String(),
        ])
        ->assertForbidden();

    $this->actingAs($superAdmin)
        ->get(route('admin.staff.edit', ['user' => $superAdmin->ulid]))
        ->assertForbidden();
})->group('T-AD-25');

it('records data.customer_viewed, enforces role isolation on user routes, and returns 404 on wrong role ULIDs', function (): void {
    $superAdmin = b8SuperAdmin();
    $cinemaAdmin = User::factory()->cinemaAdmin()->withTwoFactor()->create();
    $customer = User::factory()->create(['name' => 'Ani Kusuma', 'email' => 'ani.kusuma@example.com']);
    Booking::factory()->for($customer)->paid()->create();

    // Cinema admin gets 403 on Super Admin routes
    $this->actingAs($cinemaAdmin)->get(route('admin.staff.index'))->assertForbidden();
    $this->actingAs($cinemaAdmin)->get(route('admin.customers.index'))->assertForbidden();
    $this->actingAs($cinemaAdmin)->get(route('admin.customers.show', ['user' => $customer->ulid]))->assertForbidden();

    // Cross-type ULID returns 404
    $this->actingAs($superAdmin)->get(route('admin.staff.show', ['user' => $customer->ulid]))->assertNotFound();
    $this->actingAs($superAdmin)->get(route('admin.customers.show', ['user' => $cinemaAdmin->ulid]))->assertNotFound();

    // Super admin viewing customer detail records audit
    $this->actingAs($superAdmin)
        ->get(route('admin.customers.show', ['user' => $customer->ulid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/customers/show')
            ->where('customer.ulid', $customer->ulid)
            ->where('booking_summary.paid', 1)
            ->missing('customer.id')
            ->missing('auth.user.id')
        );

    $audit = AuditLog::query()
        ->where('event', 'data.customer_viewed')
        ->where('subject_id', $customer->id)
        ->first();
    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Data);

    // Lock customer via HTTP
    $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.customers.lock', ['user' => $customer->ulid]), [
            'reason' => 'Aktivitas tidak wajar',
        ])
        ->assertRedirect(route('admin.customers.show', ['user' => $customer->ulid], absolute: false));

    expect($customer->fresh()?->locked_at)->not->toBeNull();
})->group('T-AD-18', 'T-AD-20', 'T-AD-24');

it('returns HTTP 409 when updating staff with stale updated_at', function (): void {
    $superAdmin = b8SuperAdmin();
    $cinema = Cinema::factory()->create();
    $target = User::factory()->cinemaAdmin($cinema)->withTwoFactor()->create();

    $this->actingAs($superAdmin)
        ->putJson(route('admin.staff.update', ['user' => $target->ulid]), [
            'name' => 'Konflik Staf',
            'role' => UserRole::CinemaAdmin->value,
            'cinema' => $cinema->slug,
            'updated_at' => $target->updated_at?->subMinute()->toIso8601String(),
        ])
        ->assertStatus(409);
})->group('T-AD-28', 'T-VL-20');

it('keeps staff and customer list query counts constant, ignores invalid sort/per_page, and validates boundaries', function (): void {
    $superAdmin = b8SuperAdmin();
    $cinema = Cinema::factory()->create();

    User::factory()->count(3)->cinemaAdmin($cinema)->withTwoFactor()->create();
    User::factory()->count(3)->create();

    $this->actingAs($superAdmin)
        ->get(route('admin.staff.index', ['sort' => 'id', 'per_page' => 999]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/staff/index')
            ->where('filters.sort', 'created_at')
            ->where('filters.per_page', 20)
            ->missing('staff.data.0.id')
            ->missing('staff.data.0.password')
            ->missing('auth.user.id')
        );

    $this->actingAs($superAdmin)
        ->get(route('admin.customers.index', ['sort' => 'password', 'per_page' => 5]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/customers/index')
            ->where('filters.sort', 'created_at')
            ->where('filters.per_page', 20)
            ->missing('customers.data.0.id')
        );

    $measure = function (string $routeName) use ($superAdmin): int {
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $this->actingAs($superAdmin)->get(route($routeName))->assertOk();

        return $queries;
    };

    $staffSmall = $measure('admin.staff.index');
    $customerSmall = $measure('admin.customers.index');

    User::factory()->count(6)->cinemaAdmin($cinema)->withTwoFactor()->create();
    User::factory()->count(6)->create();

    expect($measure('admin.staff.index'))->toBe($staffSmall)
        ->and($measure('admin.customers.index'))->toBe($customerSmall);

    // Boundary validation on StaffStoreRequest & AccountLockRequest
    $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.staff.store'), [
            'name' => 'A1<script>',
            'email' => 'not-an-email',
            'role' => UserRole::SuperAdmin->value,
            'cinema' => 'missing-slug',
        ])
        ->assertSessionHasErrors(['name', 'email', 'role', 'cinema']);

    $target = User::factory()->create();
    $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.customers.lock', ['user' => $target->ulid]), [
            'reason' => 'abcd',
        ])
        ->assertSessionHasErrors(['reason']);
})->group('T-AD-29', 'T-VL-01', 'T-VL-08');
