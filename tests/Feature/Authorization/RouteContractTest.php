<?php

declare(strict_types=1);

use App\Http\Middleware\RequirePasswordConfirmationOnStaffPrivilegeChange;
use App\Support\RateLimitCatalog;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

/**
 * @return list<array{method: string, uri: string, name: string|null, action: string, middleware: list<string>}>
 */
function registeredRouteEntries(): array
{
    Artisan::call('route:list', ['--json' => true]);

    /** @var list<array{method: string, uri: string, name: string|null, action: string, middleware: list<string>}> $decoded */
    $decoded = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

    return $decoded;
}

it('matches the contracted MVP route list with no unlisted or post-MVP routes', function (): void {
    $expectedRoutes = [
        'home' => ['method' => 'GET|HEAD', 'uri' => '/'],
        'films.index' => ['method' => 'GET|HEAD', 'uri' => 'films'],
        'films.show' => ['method' => 'GET|HEAD', 'uri' => 'films/{film:slug}'],
        'cinemas.index' => ['method' => 'GET|HEAD', 'uri' => 'cinemas'],
        'cinemas.show' => ['method' => 'GET|HEAD', 'uri' => 'cinemas/{cinema:slug}'],
        'showtimes.show' => ['method' => 'GET|HEAD', 'uri' => 'showtimes/{showtime:ulid}'],
        'bookings.index' => ['method' => 'GET|HEAD', 'uri' => 'bookings'],
        'bookings.store' => ['method' => 'POST', 'uri' => 'showtimes/{showtime:ulid}/bookings'],
        'bookings.show' => ['method' => 'GET|HEAD', 'uri' => 'bookings/{booking:ulid}'],
        'bookings.cancel' => ['method' => 'POST', 'uri' => 'bookings/{booking:ulid}/cancel'],
        'bookings.payments.store' => ['method' => 'POST', 'uri' => 'bookings/{booking:ulid}/payments'],
        'bookings.payments.show' => ['method' => 'GET|HEAD', 'uri' => 'bookings/{booking:ulid}/payments/{payment:ulid}'],
        'gateway.simulated.show' => ['method' => 'GET|HEAD', 'uri' => 'simulated-gateway/{payment:ulid}'],
        'gateway.simulated.store' => ['method' => 'POST', 'uri' => 'simulated-gateway/{payment:ulid}'],
        'tickets.show' => ['method' => 'GET|HEAD', 'uri' => 'tickets/{ticket:ulid}'],
        'tickets.qr' => ['method' => 'GET|HEAD', 'uri' => 'tickets/{ticket:ulid}/qr.svg'],
        'validator.dashboard' => ['method' => 'GET|HEAD', 'uri' => 'validator'],
        'validator.validations.store' => ['method' => 'POST', 'uri' => 'validator/validations'],
        'validator.history' => ['method' => 'GET|HEAD', 'uri' => 'validator/history'],
        'webhooks.payments.simulated' => ['method' => 'POST', 'uri' => 'webhooks/payments/simulated'],
        'dashboard' => ['method' => 'GET|HEAD', 'uri' => 'dashboard'],
        'login' => ['method' => 'GET|HEAD', 'uri' => 'login'],
        'login.store' => ['method' => 'POST', 'uri' => 'login'],
        'logout' => ['method' => 'POST', 'uri' => 'logout'],
        'register' => ['method' => 'GET|HEAD', 'uri' => 'register'],
        'register.store' => ['method' => 'POST', 'uri' => 'register'],
        'password.request' => ['method' => 'GET|HEAD', 'uri' => 'forgot-password'],
        'password.email' => ['method' => 'POST', 'uri' => 'forgot-password'],
        'password.reset' => ['method' => 'GET|HEAD', 'uri' => 'reset-password/{token}'],
        'password.update' => ['method' => 'POST', 'uri' => 'reset-password'],
        'verification.notice' => ['method' => 'GET|HEAD', 'uri' => 'email/verify'],
        'verification.verify' => ['method' => 'GET|HEAD', 'uri' => 'email/verify/{ulid}/{hash}'],
        'verification.send' => ['method' => 'POST', 'uri' => 'email/verification-notification'],
        'password.confirm' => ['method' => 'GET|HEAD', 'uri' => 'user/confirm-password'],
        'password.confirmation' => ['method' => 'GET|HEAD', 'uri' => 'user/confirmed-password-status'],
        'password.confirm.store' => ['method' => 'POST', 'uri' => 'user/confirm-password'],
        'two-factor.login' => ['method' => 'GET|HEAD', 'uri' => 'two-factor-challenge'],
        'two-factor.login.store' => ['method' => 'POST', 'uri' => 'two-factor-challenge'],
        'two-factor.enable' => ['method' => 'POST', 'uri' => 'user/two-factor-authentication'],
        'two-factor.confirm' => ['method' => 'POST', 'uri' => 'user/confirmed-two-factor-authentication'],
        'two-factor.disable' => ['method' => 'DELETE', 'uri' => 'user/two-factor-authentication'],
        'two-factor.qr-code' => ['method' => 'GET|HEAD', 'uri' => 'user/two-factor-qr-code'],
        'two-factor.secret-key' => ['method' => 'GET|HEAD', 'uri' => 'user/two-factor-secret-key'],
        'two-factor.recovery-codes' => ['method' => 'GET|HEAD', 'uri' => 'user/two-factor-recovery-codes'],
        'two-factor.regenerate-recovery-codes' => ['method' => 'POST', 'uri' => 'user/two-factor-recovery-codes'],
        'settings.profile.edit' => ['method' => 'GET|HEAD', 'uri' => 'settings/profile'],
        'settings.profile.update' => ['method' => 'PATCH', 'uri' => 'settings/profile'],
        'settings.password.edit' => ['method' => 'GET|HEAD', 'uri' => 'settings/password'],
        'settings.password.update' => ['method' => 'PUT', 'uri' => 'settings/password'],
        'settings.two-factor.show' => ['method' => 'GET|HEAD', 'uri' => 'settings/two-factor'],
        'invitations.accept.show' => ['method' => 'GET|HEAD', 'uri' => 'invitations/{user:ulid}/accept'],
        'invitations.accept.store' => ['method' => 'POST', 'uri' => 'invitations/{user:ulid}/accept'],
        'admin.dashboard' => ['method' => 'GET|HEAD', 'uri' => 'admin'],
        'admin.audit-logs.index' => ['method' => 'GET|HEAD', 'uri' => 'admin/audit-logs'],
        'admin.bookings.index' => ['method' => 'GET|HEAD', 'uri' => 'admin/bookings'],
        'admin.bookings.show' => ['method' => 'GET|HEAD', 'uri' => 'admin/bookings/{booking}'],
        'admin.reports.sales' => ['method' => 'GET|HEAD', 'uri' => 'admin/reports/sales'],
        'admin.reports.sales.export' => ['method' => 'GET|HEAD', 'uri' => 'admin/reports/sales/export'],
        'admin.films.index' => ['method' => 'GET|HEAD', 'uri' => 'admin/films'],
        'admin.films.create' => ['method' => 'GET|HEAD', 'uri' => 'admin/films/create'],
        'admin.films.store' => ['method' => 'POST', 'uri' => 'admin/films'],
        'admin.films.edit' => ['method' => 'GET|HEAD', 'uri' => 'admin/films/{film}/edit'],
        'admin.films.update' => ['method' => 'PUT', 'uri' => 'admin/films/{film}'],
        'admin.films.destroy' => ['method' => 'DELETE', 'uri' => 'admin/films/{film}'],
        'admin.films.restore' => ['method' => 'POST', 'uri' => 'admin/films/{film}/restore'],
        'admin.cinemas.index' => ['method' => 'GET|HEAD', 'uri' => 'admin/cinemas'],
        'admin.cinemas.create' => ['method' => 'GET|HEAD', 'uri' => 'admin/cinemas/create'],
        'admin.cinemas.store' => ['method' => 'POST', 'uri' => 'admin/cinemas'],
        'admin.cinemas.edit' => ['method' => 'GET|HEAD', 'uri' => 'admin/cinemas/{cinema}/edit'],
        'admin.cinemas.update' => ['method' => 'PUT', 'uri' => 'admin/cinemas/{cinema}'],
        'admin.cinemas.disable' => ['method' => 'POST', 'uri' => 'admin/cinemas/{cinema}/disable'],
        'admin.cinemas.enable' => ['method' => 'POST', 'uri' => 'admin/cinemas/{cinema}/enable'],
        'admin.studios.index' => ['method' => 'GET|HEAD', 'uri' => 'admin/studios'],
        'admin.studios.create' => ['method' => 'GET|HEAD', 'uri' => 'admin/studios/create'],
        'admin.studios.store' => ['method' => 'POST', 'uri' => 'admin/studios'],
        'admin.studios.edit' => ['method' => 'GET|HEAD', 'uri' => 'admin/studios/{studio}/edit'],
        'admin.studios.update' => ['method' => 'PUT', 'uri' => 'admin/studios/{studio}'],
        'admin.studios.destroy' => ['method' => 'DELETE', 'uri' => 'admin/studios/{studio}'],
        'admin.studios.layout.edit' => ['method' => 'GET|HEAD', 'uri' => 'admin/studios/{studio}/layout'],
        'admin.studios.layout.update' => ['method' => 'PUT', 'uri' => 'admin/studios/{studio}/layout'],
        'admin.pricing-rules.index' => ['method' => 'GET|HEAD', 'uri' => 'admin/pricing-rules'],
        'admin.pricing-rules.update' => ['method' => 'PUT', 'uri' => 'admin/pricing-rules'],
        'admin.showtimes.index' => ['method' => 'GET|HEAD', 'uri' => 'admin/showtimes'],
        'admin.showtimes.create' => ['method' => 'GET|HEAD', 'uri' => 'admin/showtimes/create'],
        'admin.showtimes.store' => ['method' => 'POST', 'uri' => 'admin/showtimes'],
        'admin.showtimes.edit' => ['method' => 'GET|HEAD', 'uri' => 'admin/showtimes/{showtime}/edit'],
        'admin.showtimes.update' => ['method' => 'PUT', 'uri' => 'admin/showtimes/{showtime}'],
        'admin.showtimes.destroy' => ['method' => 'DELETE', 'uri' => 'admin/showtimes/{showtime}'],
        'admin.staff.index' => ['method' => 'GET|HEAD', 'uri' => 'admin/staff'],
        'admin.staff.create' => ['method' => 'GET|HEAD', 'uri' => 'admin/staff/create'],
        'admin.staff.store' => ['method' => 'POST', 'uri' => 'admin/staff'],
        'admin.staff.show' => ['method' => 'GET|HEAD', 'uri' => 'admin/staff/{user}'],
        'admin.staff.edit' => ['method' => 'GET|HEAD', 'uri' => 'admin/staff/{user}/edit'],
        'admin.staff.update' => ['method' => 'PUT', 'uri' => 'admin/staff/{user}'],
        'admin.staff.lock' => ['method' => 'POST', 'uri' => 'admin/staff/{user}/lock'],
        'admin.staff.unlock' => ['method' => 'POST', 'uri' => 'admin/staff/{user}/unlock'],
        'admin.staff.invitation' => ['method' => 'POST', 'uri' => 'admin/staff/{user}/resend-invitation'],
        'admin.staff.reset-2fa' => ['method' => 'POST', 'uri' => 'admin/staff/{user}/reset-two-factor'],
        'admin.customers.index' => ['method' => 'GET|HEAD', 'uri' => 'admin/customers'],
        'admin.customers.show' => ['method' => 'GET|HEAD', 'uri' => 'admin/customers/{user}'],
        'admin.customers.lock' => ['method' => 'POST', 'uri' => 'admin/customers/{user}/lock'],
        'admin.customers.unlock' => ['method' => 'POST', 'uri' => 'admin/customers/{user}/unlock'],
        'admin.config.show' => ['method' => 'GET|HEAD', 'uri' => 'admin/config'],
        'csp.report' => ['method' => 'POST', 'uri' => 'csp-report'],
    ];

    $postMvpRouteNames = [
        'settings.sessions.index',
        'settings.sessions.destroy',
        'admin.showtimes.bulk',
    ];

    $entries = registeredRouteEntries();
    $seenNames = [];

    foreach ($entries as $entry) {
        if ($entry['uri'] === 'up') {
            expect($entry['method'])->toBe('GET|HEAD');

            continue;
        }

        $name = $entry['name'];
        expect($name)->not->toBeNull("Unnamed route detected for URI [{$entry['uri']}].");
        assert(is_string($name));

        expect($postMvpRouteNames)->not->toContain($name)
            ->and(array_key_exists($name, $expectedRoutes))->toBeTrue("Uncontracted route [{$name}] ({$entry['uri']}) detected.");

        expect($entry['method'])->toBe($expectedRoutes[$name]['method'])
            ->and($entry['uri'])->toBe($expectedRoutes[$name]['uri']);

        $seenNames[] = $name;
    }

    sort($seenNames);
    $expectedNames = array_keys($expectedRoutes);
    sort($expectedNames);

    expect($seenNames)->toBe($expectedNames);
})->group('T-RT-01');

it('enforces unique lowercase dot-notation names on all named routes', function (): void {
    $entries = registeredRouteEntries();
    $names = [];

    foreach ($entries as $entry) {
        if ($entry['uri'] === 'up') {
            continue;
        }

        $name = $entry['name'];
        expect($name)->toBeString()
            ->toMatch('/^[a-z0-9-]+(\.[a-z0-9-]+)*$/');

        $names[] = $name;
    }

    expect(count($names))->toBe(count(array_unique($names)));
})->group('T-RT-02');

it('ensures GET routes never map to mutating actions and no ANY-verb routes exist', function (): void {
    $mutatingMethodNames = [
        'store',
        'update',
        'destroy',
        'delete',
        'restore',
        'cancel',
        'disable',
        'enable',
        'lock',
        'unlock',
        'reset',
    ];

    /** @var list<RoutingRoute> $routes */
    $routes = iterator_to_array(Route::getRoutes()->getIterator());

    foreach ($routes as $route) {
        $methods = $route->methods();
        $hasGet = in_array('GET', $methods, true);
        $hasMutatingVerb = array_intersect($methods, ['POST', 'PUT', 'PATCH', 'DELETE']) !== [];

        expect($hasGet && $hasMutatingVerb)->toBeFalse("Route [{$route->uri()}] mixes GET and mutating HTTP verbs.");

        if (! $hasGet || $route->getName() === 'verification.verify') {
            continue;
        }

        $actionMethod = $route->getActionMethod();
        expect(in_array(strtolower($actionMethod), $mutatingMethodNames, true))->toBeFalse();
    }
})->group('T-RT-03');

it('enforces contracted middleware stacks on account and admin routes', function (): void {
    $routes = Route::getRoutes();

    $reset2fa = $routes->getByName('admin.staff.reset-2fa');
    expect($reset2fa)->not->toBeNull();
    assert($reset2fa instanceof RoutingRoute);
    expect($reset2fa->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('role:cinema_admin,super_admin')
        ->toContain('two-factor.required')
        ->toContain('no-store')
        ->toContain('role:super_admin')
        ->toContain('password.confirm');

    foreach (['admin.films.destroy', 'admin.cinemas.disable', 'admin.staff.store', 'admin.staff.lock', 'admin.staff.unlock', 'admin.customers.lock', 'admin.customers.unlock'] as $confirmRouteName) {
        $confirmRoute = $routes->getByName($confirmRouteName);
        expect($confirmRoute)->not->toBeNull();
        assert($confirmRoute instanceof RoutingRoute);
        expect($confirmRoute->gatherMiddleware())
            ->toContain('role:super_admin')
            ->toContain('password.confirm')
            ->toContain('throttle:admin-write');
    }

    $staffUpdate = $routes->getByName('admin.staff.update');
    expect($staffUpdate)->not->toBeNull();
    assert($staffUpdate instanceof RoutingRoute);
    expect($staffUpdate->gatherMiddleware())
        ->toContain('role:super_admin')
        ->toContain(RequirePasswordConfirmationOnStaffPrivilegeChange::class)
        ->toContain('throttle:admin-write');

    $studioDestroy = $routes->getByName('admin.studios.destroy');
    expect($studioDestroy)->not->toBeNull();
    assert($studioDestroy instanceof RoutingRoute);
    expect($studioDestroy->gatherMiddleware())
        ->toContain('role:cinema_admin,super_admin')
        ->toContain('password.confirm')
        ->toContain('throttle:admin-write');

    foreach (['settings.profile.edit', 'settings.profile.update', 'settings.password.edit', 'settings.password.update', 'settings.two-factor.show'] as $settingsRouteName) {
        $route = $routes->getByName($settingsRouteName);
        expect($route)->not->toBeNull();
        assert($route instanceof RoutingRoute);

        expect($route->gatherMiddleware())
            ->toContain('auth')
            ->toContain('account.not-locked')
            ->toContain('session.policy')
            ->toContain('no-store');
    }

    $passwordEdit = $routes->getByName('settings.password.edit');
    $passwordUpdate = $routes->getByName('settings.password.update');
    assert($passwordEdit instanceof RoutingRoute && $passwordUpdate instanceof RoutingRoute);

    expect($passwordEdit->gatherMiddleware())->toContain('password.confirm')
        ->and($passwordUpdate->gatherMiddleware())->toContain('password.confirm');

    $bookingsIndex = $routes->getByName('bookings.index');
    $bookingsStore = $routes->getByName('bookings.store');
    $bookingsShow = $routes->getByName('bookings.show');
    $bookingsCancel = $routes->getByName('bookings.cancel');
    assert($bookingsIndex instanceof RoutingRoute && $bookingsStore instanceof RoutingRoute && $bookingsShow instanceof RoutingRoute && $bookingsCancel instanceof RoutingRoute);

    expect($bookingsIndex->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('no-store')
        ->toContain('throttle:global');

    expect($bookingsStore->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('verified')
        ->toContain('throttle:hold-seats');

    expect($bookingsShow->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('no-store')
        ->toContain('throttle:global');

    expect($bookingsCancel->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('verified')
        ->toContain('throttle:global');

    $paymentsStore = $routes->getByName('bookings.payments.store');
    $simulatedGatewayShow = $routes->getByName('gateway.simulated.show');
    assert($paymentsStore instanceof RoutingRoute && $simulatedGatewayShow instanceof RoutingRoute);

    expect($paymentsStore->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('verified')
        ->toContain('simulation.enabled')
        ->toContain('throttle:payment');

    expect($simulatedGatewayShow->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('simulation.enabled')
        ->toContain('no-store')
        ->toContain('throttle:payment');

    $paymentsShow = $routes->getByName('bookings.payments.show');
    $simulatedGatewayStore = $routes->getByName('gateway.simulated.store');
    $webhookSimulated = $routes->getByName('webhooks.payments.simulated');
    assert($paymentsShow instanceof RoutingRoute && $simulatedGatewayStore instanceof RoutingRoute && $webhookSimulated instanceof RoutingRoute);

    expect($paymentsShow->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('no-store')
        ->toContain('throttle:payment-status');

    expect($simulatedGatewayStore->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('verified')
        ->toContain('simulation.enabled')
        ->toContain('throttle:payment');

    expect($webhookSimulated->gatherMiddleware())
        ->toContain('throttle:webhook')
        ->not->toContain('web')
        ->not->toContain('Illuminate\Session\Middleware\StartSession');

    $ticketsShow = $routes->getByName('tickets.show');
    $ticketsQr = $routes->getByName('tickets.qr');
    assert($ticketsShow instanceof RoutingRoute && $ticketsQr instanceof RoutingRoute);

    expect($ticketsShow->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('no-store')
        ->toContain('throttle:global');

    expect($ticketsQr->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('no-store')
        ->toContain('throttle:global');

    $validatorDashboard = $routes->getByName('validator.dashboard');
    $validatorStore = $routes->getByName('validator.validations.store');
    $validatorHistory = $routes->getByName('validator.history');
    assert($validatorDashboard instanceof RoutingRoute && $validatorStore instanceof RoutingRoute && $validatorHistory instanceof RoutingRoute);

    expect($validatorDashboard->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('role:validator')
        ->toContain('no-store')
        ->toContain('throttle:global');

    expect($validatorStore->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('role:validator')
        ->toContain('no-store')
        ->toContain('throttle:validate-ticket');

    expect($validatorHistory->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('role:validator')
        ->toContain('no-store')
        ->toContain('throttle:global');

    $reportsSales = $routes->getByName('admin.reports.sales');
    $reportsExport = $routes->getByName('admin.reports.sales.export');
    $adminBookingsIndex = $routes->getByName('admin.bookings.index');
    $adminBookingsShow = $routes->getByName('admin.bookings.show');
    assert($reportsSales instanceof RoutingRoute && $reportsExport instanceof RoutingRoute && $adminBookingsIndex instanceof RoutingRoute && $adminBookingsShow instanceof RoutingRoute);

    expect($adminBookingsIndex->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('role:cinema_admin,super_admin')
        ->toContain('two-factor.required')
        ->toContain('no-store')
        ->toContain('throttle:global');

    expect($adminBookingsShow->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('role:cinema_admin,super_admin')
        ->toContain('two-factor.required')
        ->toContain('no-store')
        ->toContain('throttle:global');

    expect($reportsSales->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('role:cinema_admin,super_admin')
        ->toContain('two-factor.required')
        ->toContain('no-store')
        ->toContain('throttle:global');

    expect($reportsExport->gatherMiddleware())
        ->toContain('auth')
        ->toContain('account.not-locked')
        ->toContain('session.policy')
        ->toContain('role:cinema_admin,super_admin')
        ->toContain('two-factor.required')
        ->toContain('no-store')
        ->toContain('throttle:export');
})->group('T-RT-04');

it('forbids sequential id route parameters across all routes', function (): void {
    $allowedPlaceholders = ['token', 'ulid', 'hash', 'user:ulid', 'user', 'film', 'film:slug', 'cinema', 'cinema:slug', 'studio', 'showtime', 'showtime:ulid', 'booking', 'booking:ulid', 'payment', 'payment:ulid', 'ticket', 'ticket:ulid'];

    /** @var list<RoutingRoute> $routes */
    $routes = iterator_to_array(Route::getRoutes()->getIterator());

    foreach ($routes as $route) {
        preg_match_all('/\{([^}]+)\}/', $route->uri(), $matches);

        foreach ($matches[1] as $placeholder) {
            expect($placeholder)->not->toBe('id')
                ->not->toEndWith('_id')
                ->not->toEndWith(':id')
                ->and($allowedPlaceholders)->toContain($placeholder);
        }
    }
})->group('T-RT-06');

it('restricts health readiness endpoint to internal addresses in Nginx config', function (): void {
    $nginxConfig = file_get_contents(base_path('docker/nginx/default.conf'));

    expect($nginxConfig)->not->toBeFalse()
        ->toContain('location = /health/ready')
        ->toContain('allow 127.0.0.1;')
        ->toContain('deny all;');
})->group('T-RT-07');

it('registers all named rate limiters referenced by routes', function (): void {
    foreach (RateLimitCatalog::ALL_LIMITERS as $catalogLimiter) {
        expect(RateLimiter::limiter($catalogLimiter))->not->toBeNull();
    }

    /** @var list<RoutingRoute> $routes */
    $routes = iterator_to_array(Route::getRoutes()->getIterator());

    foreach ($routes as $route) {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (! str_starts_with($middleware, 'throttle:')) {
                continue;
            }

            $limiterName = substr($middleware, strlen('throttle:'));

            if (preg_match('/^\d+,\d+/', $limiterName) === 1) {
                continue;
            }

            expect(RateLimiter::limiter($limiterName))
                ->not->toBeNull("Named rate limiter [{$limiterName}] on route [{$route->uri()}] is not registered.");
        }
    }
})->group('T-RT-08');
