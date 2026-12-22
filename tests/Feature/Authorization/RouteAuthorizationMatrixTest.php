<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;

it('enforces route access matrix across roles, 2fa state, and password confirmation', function (
    string $actorKey,
    string $method,
    string $routeName,
    bool $withPasswordConfirmed,
    int $expectedStatus,
    ?string $expectedRedirectRoute,
): void {
    $targetStaff = User::factory()->withRole(UserRole::CinemaAdmin)->withTwoFactor()->create();

    $actor = match ($actorKey) {
        'guest' => null,
        'unverified_customer' => User::factory()->unverified()->create(),
        'customer' => User::factory()->create(),
        'validator' => User::factory()->withRole(UserRole::Validator)->create(),
        'validator_assigned' => User::factory()->validator()->create(),
        'cinema_admin_no_2fa' => User::factory()->withRole(UserRole::CinemaAdmin)->create(),
        'cinema_admin_2fa' => User::factory()->withRole(UserRole::CinemaAdmin)->withTwoFactor()->create(),
        'cinema_admin_assigned_2fa' => User::factory()->cinemaAdmin()->withTwoFactor()->create(),
        'super_admin_no_2fa' => User::factory()->withRole(UserRole::SuperAdmin)->create(),
        'super_admin_2fa' => User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create(),
    };

    $url = match ($routeName) {
        'admin.staff.reset-2fa' => route('admin.staff.reset-2fa', ['user' => $targetStaff->ulid]),
        default => route($routeName),
    };

    $request = $actor !== null ? $this->actingAs($actor) : $this;

    if ($withPasswordConfirmed) {
        $request = $request->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);
    }

    $response = $request->call($method, $url);
    $response->assertStatus($expectedStatus);

    if ($expectedRedirectRoute !== null) {
        $response->assertRedirect(route($expectedRedirectRoute));
    }
})->with([
    'guest home' => ['guest', 'GET', 'home', false, 200, null],
    'guest dashboard redirects to login' => ['guest', 'GET', 'dashboard', false, 302, 'login'],
    'guest bookings index redirects to login' => ['guest', 'GET', 'bookings.index', false, 302, 'login'],
    'unverified customer bookings index ok' => ['unverified_customer', 'GET', 'bookings.index', false, 200, null],
    'customer bookings index ok' => ['customer', 'GET', 'bookings.index', false, 200, null],
    'validator bookings index forbidden' => ['validator', 'GET', 'bookings.index', false, 403, null],
    'cinema admin assigned with 2fa bookings index forbidden' => ['cinema_admin_assigned_2fa', 'GET', 'bookings.index', false, 403, null],
    'super admin with 2fa bookings index forbidden' => ['super_admin_2fa', 'GET', 'bookings.index', false, 403, null],
    'guest profile redirects to login' => ['guest', 'GET', 'settings.profile.edit', false, 302, 'login'],
    'guest admin reset-2fa redirects to login' => ['guest', 'POST', 'admin.staff.reset-2fa', false, 302, 'login'],
    'guest admin dashboard redirects to login' => ['guest', 'GET', 'admin.dashboard', false, 302, 'login'],
    'guest admin staff index redirects to login' => ['guest', 'GET', 'admin.staff.index', false, 302, 'login'],
    'guest admin customers index redirects to login' => ['guest', 'GET', 'admin.customers.index', false, 302, 'login'],
    'guest admin audit logs redirects to login' => ['guest', 'GET', 'admin.audit-logs.index', false, 302, 'login'],
    'guest admin bookings index redirects to login' => ['guest', 'GET', 'admin.bookings.index', false, 302, 'login'],
    'guest admin reports sales redirects to login' => ['guest', 'GET', 'admin.reports.sales', false, 302, 'login'],
    'guest admin reports export redirects to login' => ['guest', 'GET', 'admin.reports.sales.export', false, 302, 'login'],
    'guest admin config redirects to login' => ['guest', 'GET', 'admin.config.show', false, 302, 'login'],

    'unverified customer dashboard redirects to verification notice' => ['unverified_customer', 'GET', 'dashboard', false, 302, 'verification.notice'],
    'customer dashboard ok' => ['customer', 'GET', 'dashboard', false, 200, null],
    'customer settings password without confirm redirects' => ['customer', 'GET', 'settings.password.edit', false, 302, 'password.confirm'],
    'customer settings password with confirm ok' => ['customer', 'GET', 'settings.password.edit', true, 200, null],
    'customer admin reset-2fa forbidden' => ['customer', 'POST', 'admin.staff.reset-2fa', true, 403, null],
    'customer admin studios index forbidden' => ['customer', 'GET', 'admin.studios.index', false, 403, null],
    'customer admin pricing rules forbidden' => ['customer', 'GET', 'admin.pricing-rules.index', false, 403, null],
    'customer admin showtimes index forbidden' => ['customer', 'GET', 'admin.showtimes.index', false, 403, null],
    'customer admin showtimes create forbidden' => ['customer', 'GET', 'admin.showtimes.create', false, 403, null],
    'customer admin dashboard forbidden' => ['customer', 'GET', 'admin.dashboard', false, 403, null],
    'customer admin staff index forbidden' => ['customer', 'GET', 'admin.staff.index', false, 403, null],
    'customer admin customers index forbidden' => ['customer', 'GET', 'admin.customers.index', false, 403, null],
    'customer admin audit logs forbidden' => ['customer', 'GET', 'admin.audit-logs.index', false, 403, null],
    'customer admin bookings index forbidden' => ['customer', 'GET', 'admin.bookings.index', false, 403, null],
    'customer admin reports sales forbidden' => ['customer', 'GET', 'admin.reports.sales', false, 403, null],
    'customer admin reports export forbidden' => ['customer', 'GET', 'admin.reports.sales.export', false, 403, null],
    'customer admin config forbidden' => ['customer', 'GET', 'admin.config.show', false, 403, null],

    'validator dashboard ok' => ['validator', 'GET', 'dashboard', false, 200, null],
    'validator admin reset-2fa forbidden' => ['validator', 'POST', 'admin.staff.reset-2fa', true, 403, null],
    'validator admin studios index forbidden' => ['validator', 'GET', 'admin.studios.index', false, 403, null],
    'validator admin pricing rules forbidden' => ['validator', 'GET', 'admin.pricing-rules.index', false, 403, null],
    'validator admin showtimes index forbidden' => ['validator', 'GET', 'admin.showtimes.index', false, 403, null],
    'validator admin showtimes create forbidden' => ['validator', 'GET', 'admin.showtimes.create', false, 403, null],
    'validator admin dashboard forbidden' => ['validator', 'GET', 'admin.dashboard', false, 403, null],
    'validator admin staff index forbidden' => ['validator', 'GET', 'admin.staff.index', false, 403, null],
    'validator admin customers index forbidden' => ['validator', 'GET', 'admin.customers.index', false, 403, null],
    'validator admin audit logs forbidden' => ['validator', 'GET', 'admin.audit-logs.index', false, 403, null],
    'validator admin bookings index forbidden' => ['validator', 'GET', 'admin.bookings.index', false, 403, null],
    'validator admin reports sales forbidden' => ['validator', 'GET', 'admin.reports.sales', false, 403, null],
    'validator admin reports export forbidden' => ['validator', 'GET', 'admin.reports.sales.export', false, 403, null],
    'validator admin config forbidden' => ['validator', 'GET', 'admin.config.show', false, 403, null],
    'guest validator dashboard redirects to login' => ['guest', 'GET', 'validator.dashboard', false, 302, 'login'],
    'guest validator history redirects to login' => ['guest', 'GET', 'validator.history', false, 302, 'login'],
    'customer validator dashboard forbidden' => ['customer', 'GET', 'validator.dashboard', false, 403, null],
    'customer validator history forbidden' => ['customer', 'GET', 'validator.history', false, 403, null],
    'unassigned validator dashboard forbidden' => ['validator', 'GET', 'validator.dashboard', false, 403, null],
    'unassigned validator history forbidden' => ['validator', 'GET', 'validator.history', false, 403, null],
    'assigned validator dashboard ok' => ['validator_assigned', 'GET', 'validator.dashboard', false, 200, null],
    'assigned validator history ok' => ['validator_assigned', 'GET', 'validator.history', false, 200, null],
    'cinema admin validator dashboard forbidden' => ['cinema_admin_assigned_2fa', 'GET', 'validator.dashboard', false, 403, null],
    'cinema admin validator history forbidden' => ['cinema_admin_assigned_2fa', 'GET', 'validator.history', false, 403, null],
    'super admin validator dashboard forbidden' => ['super_admin_2fa', 'GET', 'validator.dashboard', false, 403, null],
    'super admin validator history forbidden' => ['super_admin_2fa', 'GET', 'validator.history', false, 403, null],

    'cinema admin without 2fa dashboard redirects to setup' => ['cinema_admin_no_2fa', 'GET', 'dashboard', false, 302, 'settings.two-factor.show'],
    'cinema admin without 2fa admin reset-2fa redirects to setup' => ['cinema_admin_no_2fa', 'POST', 'admin.staff.reset-2fa', true, 302, 'settings.two-factor.show'],
    'cinema admin without 2fa studios index redirects to setup' => ['cinema_admin_no_2fa', 'GET', 'admin.studios.index', false, 302, 'settings.two-factor.show'],
    'cinema admin without 2fa showtimes index redirects to setup' => ['cinema_admin_no_2fa', 'GET', 'admin.showtimes.index', false, 302, 'settings.two-factor.show'],
    'cinema admin without 2fa admin dashboard redirects to setup' => ['cinema_admin_no_2fa', 'GET', 'admin.dashboard', false, 302, 'settings.two-factor.show'],
    'cinema admin without 2fa audit logs redirects to setup' => ['cinema_admin_no_2fa', 'GET', 'admin.audit-logs.index', false, 302, 'settings.two-factor.show'],
    'cinema admin without 2fa bookings index redirects to setup' => ['cinema_admin_no_2fa', 'GET', 'admin.bookings.index', false, 302, 'settings.two-factor.show'],
    'cinema admin without 2fa reports sales redirects to setup' => ['cinema_admin_no_2fa', 'GET', 'admin.reports.sales', false, 302, 'settings.two-factor.show'],
    'cinema admin without 2fa reports export redirects to setup' => ['cinema_admin_no_2fa', 'GET', 'admin.reports.sales.export', false, 302, 'settings.two-factor.show'],
    'cinema admin with 2fa admin reset-2fa forbidden (super admin only)' => ['cinema_admin_2fa', 'POST', 'admin.staff.reset-2fa', true, 403, null],
    'cinema admin assigned with 2fa films index ok' => ['cinema_admin_assigned_2fa', 'GET', 'admin.films.index', false, 200, null],
    'cinema admin assigned with 2fa films create forbidden' => ['cinema_admin_assigned_2fa', 'GET', 'admin.films.create', false, 403, null],
    'cinema admin assigned with 2fa cinemas index ok' => ['cinema_admin_assigned_2fa', 'GET', 'admin.cinemas.index', false, 200, null],
    'cinema admin assigned with 2fa cinemas create forbidden' => ['cinema_admin_assigned_2fa', 'GET', 'admin.cinemas.create', false, 403, null],
    'cinema admin assigned with 2fa studios index ok' => ['cinema_admin_assigned_2fa', 'GET', 'admin.studios.index', false, 200, null],
    'cinema admin assigned with 2fa studios create ok' => ['cinema_admin_assigned_2fa', 'GET', 'admin.studios.create', false, 200, null],
    'cinema admin assigned with 2fa pricing rules index ok' => ['cinema_admin_assigned_2fa', 'GET', 'admin.pricing-rules.index', false, 200, null],
    'cinema admin assigned with 2fa showtimes index ok' => ['cinema_admin_assigned_2fa', 'GET', 'admin.showtimes.index', false, 200, null],
    'cinema admin assigned with 2fa showtimes create ok' => ['cinema_admin_assigned_2fa', 'GET', 'admin.showtimes.create', false, 200, null],
    'cinema admin assigned with 2fa dashboard ok' => ['cinema_admin_assigned_2fa', 'GET', 'admin.dashboard', false, 200, null],
    'cinema admin assigned with 2fa audit logs ok' => ['cinema_admin_assigned_2fa', 'GET', 'admin.audit-logs.index', false, 200, null],
    'cinema admin assigned with 2fa bookings index ok' => ['cinema_admin_assigned_2fa', 'GET', 'admin.bookings.index', false, 200, null],
    'cinema admin assigned with 2fa reports sales ok' => ['cinema_admin_assigned_2fa', 'GET', 'admin.reports.sales', false, 200, null],
    'cinema admin assigned with 2fa reports export ok' => ['cinema_admin_assigned_2fa', 'GET', 'admin.reports.sales.export', false, 200, null],
    'cinema admin assigned with 2fa staff index forbidden' => ['cinema_admin_assigned_2fa', 'GET', 'admin.staff.index', false, 403, null],
    'cinema admin assigned with 2fa customers index forbidden' => ['cinema_admin_assigned_2fa', 'GET', 'admin.customers.index', false, 403, null],
    'cinema admin assigned with 2fa config forbidden' => ['cinema_admin_assigned_2fa', 'GET', 'admin.config.show', false, 403, null],

    'super admin without 2fa admin reset-2fa redirects to setup' => ['super_admin_no_2fa', 'POST', 'admin.staff.reset-2fa', true, 302, 'settings.two-factor.show'],
    'super admin with 2fa without confirm redirects to password confirm' => ['super_admin_2fa', 'POST', 'admin.staff.reset-2fa', false, 302, 'password.confirm'],
    'super admin with 2fa and confirm succeeds' => ['super_admin_2fa', 'POST', 'admin.staff.reset-2fa', true, 302, null],
    'super admin with 2fa films index ok' => ['super_admin_2fa', 'GET', 'admin.films.index', false, 200, null],
    'super admin with 2fa films create ok' => ['super_admin_2fa', 'GET', 'admin.films.create', false, 200, null],
    'super admin with 2fa cinemas index ok' => ['super_admin_2fa', 'GET', 'admin.cinemas.index', false, 200, null],
    'super admin with 2fa cinemas create ok' => ['super_admin_2fa', 'GET', 'admin.cinemas.create', false, 200, null],
    'super admin with 2fa studios index ok' => ['super_admin_2fa', 'GET', 'admin.studios.index', false, 200, null],
    'super admin with 2fa studios create ok' => ['super_admin_2fa', 'GET', 'admin.studios.create', false, 200, null],
    'super admin with 2fa pricing rules index ok' => ['super_admin_2fa', 'GET', 'admin.pricing-rules.index', false, 200, null],
    'super admin with 2fa showtimes index ok' => ['super_admin_2fa', 'GET', 'admin.showtimes.index', false, 200, null],
    'super admin with 2fa showtimes create ok' => ['super_admin_2fa', 'GET', 'admin.showtimes.create', false, 200, null],
    'super admin without 2fa dashboard redirects to setup' => ['super_admin_no_2fa', 'GET', 'admin.dashboard', false, 302, 'settings.two-factor.show'],
    'super admin without 2fa staff index redirects to setup' => ['super_admin_no_2fa', 'GET', 'admin.staff.index', false, 302, 'settings.two-factor.show'],
    'super admin without 2fa customers index redirects to setup' => ['super_admin_no_2fa', 'GET', 'admin.customers.index', false, 302, 'settings.two-factor.show'],
    'super admin without 2fa audit logs redirects to setup' => ['super_admin_no_2fa', 'GET', 'admin.audit-logs.index', false, 302, 'settings.two-factor.show'],
    'super admin without 2fa bookings index redirects to setup' => ['super_admin_no_2fa', 'GET', 'admin.bookings.index', false, 302, 'settings.two-factor.show'],
    'super admin without 2fa reports sales redirects to setup' => ['super_admin_no_2fa', 'GET', 'admin.reports.sales', false, 302, 'settings.two-factor.show'],
    'super admin without 2fa reports export redirects to setup' => ['super_admin_no_2fa', 'GET', 'admin.reports.sales.export', false, 302, 'settings.two-factor.show'],
    'super admin without 2fa config redirects to setup' => ['super_admin_no_2fa', 'GET', 'admin.config.show', false, 302, 'settings.two-factor.show'],
    'super admin with 2fa dashboard ok' => ['super_admin_2fa', 'GET', 'admin.dashboard', false, 200, null],
    'super admin with 2fa staff index ok' => ['super_admin_2fa', 'GET', 'admin.staff.index', false, 200, null],
    'super admin with 2fa customers index ok' => ['super_admin_2fa', 'GET', 'admin.customers.index', false, 200, null],
    'super admin with 2fa audit logs ok' => ['super_admin_2fa', 'GET', 'admin.audit-logs.index', false, 200, null],
    'super admin with 2fa bookings index ok' => ['super_admin_2fa', 'GET', 'admin.bookings.index', false, 200, null],
    'super admin with 2fa reports sales ok' => ['super_admin_2fa', 'GET', 'admin.reports.sales', false, 200, null],
    'super admin with 2fa reports export ok' => ['super_admin_2fa', 'GET', 'admin.reports.sales.export', false, 200, null],
    'super admin with 2fa config ok' => ['super_admin_2fa', 'GET', 'admin.config.show', false, 200, null],
])->group('T-AZ-17', 'T-AZ-01', 'T-AZ-02', 'T-AZ-06', 'T-AZ-12', 'T-AZ-25', 'T-AZ-26', 'T-AD-18', 'T-AD-31');

it('records security.access_denied audit log when customer or validator accesses admin routes', function (UserRole $role): void {
    $actor = User::factory()->withRole($role)->create();
    $targetStaff = User::factory()->withRole(UserRole::CinemaAdmin)->withTwoFactor()->create();

    $this->actingAs($actor)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.staff.reset-2fa', ['user' => $targetStaff->ulid]))
        ->assertForbidden();

    $audit = AuditLog::query()
        ->where('event', 'security.access_denied')
        ->where('actor_user_id', $actor->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Security)
        ->and($audit?->metadata)->toEqual([
            'route' => 'admin.staff.reset-2fa',
            'role' => $role->value,
        ]);
})->with([
    'customer' => [UserRole::Customer],
    'validator' => [UserRole::Validator],
])->group('T-AZ-25', 'T-AZ-28');

it('ignores mass-assigned role and locked_at fields when customer updates profile', function (): void {
    $customer = User::factory()->create([
        'name' => 'Siti Aminah',
        'email' => 'siti@example.com',
    ]);

    $this->actingAs($customer)
        ->patch(route('settings.profile.update'), [
            'name' => 'Siti Aminah Baru',
            'email' => 'siti@example.com',
            'role' => UserRole::SuperAdmin->value,
            'locked_at' => now()->toDateTimeString(),
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $customer->refresh();

    expect($customer->name)->toBe('Siti Aminah Baru')
        ->and($customer->role)->toBe(UserRole::Customer)
        ->and($customer->locked_at)->toBeNull();
})->group('T-AZ-09');
