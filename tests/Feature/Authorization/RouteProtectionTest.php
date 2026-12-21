<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

/**
 * @return list<string>
 */
function routeMiddlewareList(RoutingRoute $route): array
{
    /** @var list<string> $middleware */
    $middleware = $route->gatherMiddleware();

    return $middleware;
}

it('protects every registered route with auth unless explicitly whitelisted as public', function (): void {
    $publicRouteNames = [
        'home',
        'films.index',
        'films.show',
        'cinemas.index',
        'cinemas.show',
        'showtimes.show',
        'login',
        'login.store',
        'register',
        'register.store',
        'password.request',
        'password.email',
        'password.reset',
        'password.update',
        'two-factor.login',
        'two-factor.login.store',
        'verification.notice',
        'verification.verify',
        'verification.send',
        'invitations.accept.show',
        'invitations.accept.store',
        'csp.report',
        'webhooks.payments.simulated',
    ];

    $publicUris = [
        'up',
    ];

    /** @var list<RoutingRoute> $routes */
    $routes = iterator_to_array(Route::getRoutes()->getIterator());
    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $name = $route->getName();
        $uri = ltrim($route->uri(), '/');

        if (($name !== null && in_array($name, $publicRouteNames, true)) || in_array($uri, $publicUris, true)) {
            continue;
        }

        $middleware = routeMiddlewareList($route);
        $hasAuth = array_any(
            $middleware,
            static fn (string $item): bool => $item === 'auth' || str_starts_with($item, 'auth:'),
        );

        expect($hasAuth)->toBeTrue("Route [{$uri}] ({$name}) must require auth middleware or be explicitly whitelisted.");
    }
})->group('T-AZ-14');

it('enforces role, session, lock, no-store, and 2fa middleware on admin and validator route groups', function (): void {
    /** @var list<RoutingRoute> $routes */
    $routes = iterator_to_array(Route::getRoutes()->getIterator());

    $adminRoutes = array_values(array_filter(
        $routes,
        static fn (RoutingRoute $route): bool => str_starts_with(ltrim($route->uri(), '/'), 'admin'),
    ));

    expect($adminRoutes)->not->toBeEmpty();

    foreach ($adminRoutes as $route) {
        $middleware = routeMiddlewareList($route);

        expect($middleware)->toContain('auth')
            ->toContain('account.not-locked')
            ->toContain('session.policy')
            ->toContain('two-factor.required')
            ->toContain('no-store');

        $hasRoleMiddleware = array_any(
            $middleware,
            static fn (string $item): bool => str_starts_with($item, 'role:'),
        );

        expect($hasRoleMiddleware)->toBeTrue();
    }

    $validatorRoutes = array_values(array_filter(
        $routes,
        static fn (RoutingRoute $route): bool => str_starts_with(ltrim($route->uri(), '/'), 'validator'),
    ));

    foreach ($validatorRoutes as $route) {
        $middleware = routeMiddlewareList($route);

        expect($middleware)->toContain('auth')
            ->toContain('account.not-locked')
            ->toContain('session.policy')
            ->toContain('role:validator')
            ->toContain('no-store');
    }
})->group('T-AZ-15');

it('excludes only webhook and csp-report routes from CSRF protection', function (): void {
    $csrfMiddleware = app(PreventRequestForgery::class);
    $excludedPaths = $csrfMiddleware->getExcludedPaths();
    sort($excludedPaths);

    expect($excludedPaths)->toBe(['csp-report', 'webhooks/*']);

    /** @var list<RoutingRoute> $routes */
    $routes = iterator_to_array(Route::getRoutes()->getIterator());

    foreach ($routes as $route) {
        $methods = array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']);

        if ($methods === []) {
            continue;
        }

        $uri = ltrim($route->uri(), '/');

        if (str_starts_with($uri, 'webhooks/') || $uri === 'csp-report') {
            continue;
        }

        $middleware = routeMiddlewareList($route);
        $excluded = $route->excludedMiddleware();

        expect($middleware)->toContain('web')
            ->and($excluded)->not->toContain(PreventRequestForgery::class)
            ->and($excluded)->not->toContain('Illuminate\Foundation\Http\Middleware\VerifyCsrfToken')
            ->and($excluded)->not->toContain('Illuminate\Foundation\Http\Middleware\ValidateCsrfToken');
    }
})->group('T-AZ-16', 'T-RT-05');
