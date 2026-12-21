<?php

use App\Enums\AuditCategory;
use App\Exceptions\StaleModelException;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnforceSessionPolicy;
use App\Http\Middleware\EnsureAccountNotLocked;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureSimulationEnabled;
use App\Http\Middleware\EnsureTwoFactor;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\NoStore;
use App\Http\Middleware\ResilientThrottleRequests;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\ErrorPageResponder;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::group([], __DIR__.'/../routes/webhooks.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->insertAfter(TrustProxies::class, AssignRequestId::class);

        $middleware->encryptCookies(except: ['sidebar_state']);

        $middleware->preventRequestForgery(except: [
            'webhooks/*',
            'csp-report',
        ]);

        $middleware->web(append: [
            AuthenticateSession::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'account.not-locked' => EnsureAccountNotLocked::class,
            'session.policy' => EnforceSessionPolicy::class,
            'no-store' => NoStore::class,
            'throttle' => ResilientThrottleRequests::class,
            'two-factor.required' => EnsureTwoFactor::class,
            'role' => EnsureRole::class,
            'simulation.enabled' => EnsureSimulationEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AccessDeniedHttpException $exception, Request $request): null {
            $user = $request->user();

            if (
                $user instanceof User
                && ($request->routeIs('admin.*') || $request->is('admin', 'admin/*'))
                && $request->attributes->get('security.access_denied_logged') !== true
            ) {
                $request->attributes->set('security.access_denied_logged', true);

                app(AuditLogger::class)->log(
                    category: AuditCategory::Security,
                    event: 'security.access_denied',
                    actor: $user,
                    subjectType: User::class,
                    subjectId: $user->id,
                    request: $request,
                    metadata: [
                        'route' => (string) ($request->route()?->getName() ?? ''),
                        'role' => $user->role->value,
                    ],
                );
            }

            return null;
        });

        $exceptions->render(function (StaleModelException $exception, Request $request): Response {
            if ($request->expectsJson() || $request->header('X-Inertia') !== null) {
                return response()->json(['message' => $exception->getMessage()], 409);
            }

            return response($exception->getMessage(), 409, [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        });

        $exceptions->respond(
            fn (Response $response, Throwable $exception, Request $request): Response => app(ErrorPageResponder::class)->respond($response, $exception, $request),
        );
    })->create();
