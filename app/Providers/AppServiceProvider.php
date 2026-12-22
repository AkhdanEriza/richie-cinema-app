<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\PaymentGateway;
use App\Contracts\QrRenderer;
use App\Contracts\TicketTokenSigner;
use App\Contracts\WebhookVerifier;
use App\Infrastructure\Payments\HmacWebhookVerifier;
use App\Infrastructure\Payments\SimulatedPaymentGateway;
use App\Infrastructure\Tickets\HmacTicketTokenSigner;
use App\Infrastructure\Tickets\SvgQrRenderer;
use App\Logging\LogRedactor;
use App\Models\AuditLog;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\Genre;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Observers\CatalogCacheObserver;
use App\Policies\AuditLogPolicy;
use App\Policies\ReportPolicy;
use App\Policies\UserPolicy;
use App\Support\ConfigGuard;
use App\Support\FailOpenNotPwnedVerifier;
use App\Support\RateLimitCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            UncompromisedVerifier::class,
            fn ($app): FailOpenNotPwnedVerifier => new FailOpenNotPwnedVerifier(
                $app->make(HttpFactory::class),
                3,
            ),
        );

        $this->app->bind(PaymentGateway::class, SimulatedPaymentGateway::class);
        $this->app->bind(WebhookVerifier::class, HmacWebhookVerifier::class);
        $this->app->bind(TicketTokenSigner::class, HmacTicketTokenSigner::class);
        $this->app->bind(QrRenderer::class, SvgQrRenderer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureRateLimiting();
        $this->bootConfigGuard();
        $this->configureLoggingAndRequestTracking();
        $this->configureCatalogObservers();
    }

    protected function configureCatalogObservers(): void
    {
        Film::observe(CatalogCacheObserver::class);
        Cinema::observe(CatalogCacheObserver::class);
        Studio::observe(CatalogCacheObserver::class);
        Showtime::observe(CatalogCacheObserver::class);
        Genre::observe(CatalogCacheObserver::class);
    }

    protected function configureRateLimiting(): void
    {
        ThrottleRequests::shouldHashKeys(false);
        RateLimitCatalog::register($this->app);
    }

    protected function configureLoggingAndRequestTracking(): void
    {
        $trustedProxies = config('richie_cinema.trusted_proxies');

        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            TrustProxies::at(trim($trustedProxies));
        }

        Event::listen(RequestHandled::class, function (RequestHandled $event): void {
            $requestId = $event->request->attributes->get('request_id');

            if (! is_string($requestId) || $requestId === '') {
                return;
            }

            if (! $event->response->headers->has('X-Request-Id')) {
                $event->response->headers->set('X-Request-Id', $requestId);
            }

            $startedAtNs = $event->request->attributes->get('request_started_at_ns');
            $durationMs = is_int($startedAtNs) || is_float($startedAtNs)
                ? round(max(0.0, (hrtime(true) - $startedAtNs) / 1_000_000), 2)
                : null;

            $routeName = $event->request->route()?->getName();
            $route = is_string($routeName) && $routeName !== ''
                ? $routeName
                : $this->app->make(LogRedactor::class)->maskPath($event->request->getPathInfo());

            $context = [
                'request_id' => $requestId,
                'route' => $route,
                'method' => $event->request->getMethod(),
                'status' => $event->response->getStatusCode(),
                'ip' => $event->request->ip(),
            ];

            if ($durationMs !== null) {
                $context['duration_ms'] = $durationMs;
            }

            try {
                $user = $event->request->user();
            } catch (Throwable) {
                $user = null;
            }

            if ($user instanceof User) {
                $context['user_ulid'] = $user->ulid;
                $context['role'] = $user->role->value;

                $cinemaId = $user->loadedCinemaId();
                if ($cinemaId !== null) {
                    $context['cinema_id'] = $cinemaId;
                }
            }

            Log::info('http.request_completed', $context);
        });
    }

    protected function configureAuthorization(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);

        Gate::define('reports.view-sales', [ReportPolicy::class, 'viewSales']);
        Gate::define('reports.export-sales', [ReportPolicy::class, 'exportSales']);
    }

    protected function bootConfigGuard(): void
    {
        if (defined('__PHPSTAN_RUNNING__')) {
            return;
        }

        $command = $this->resolveConsoleCommand();

        if (in_array($command, ['config:clear', 'optimize:clear'], true)) {
            return;
        }

        if ($command === 'config:cache' && $this->app->configurationIsCached()) {
            return;
        }

        $enforceProductionInvariants = ! in_array($command, ['package:discover', 'wayfinder:generate'], true);
        $allowDemoAccountPassword = $command === 'db:seed';

        $this->app->make(ConfigGuard::class)->validate(
            enforceProductionInvariants: $enforceProductionInvariants,
            allowDemoAccountPassword: $allowDemoAccountPassword,
        );
    }

    private function resolveConsoleCommand(): ?string
    {
        if (! $this->app->runningInConsole() || $this->app->runningUnitTests()) {
            return null;
        }

        $argv = $_SERVER['argv'] ?? null;
        if (! is_array($argv)) {
            return null;
        }

        $skipNext = false;

        foreach (array_slice($argv, 1) as $argument) {
            if (! is_string($argument) || $argument === '') {
                continue;
            }

            if ($skipNext) {
                $skipNext = false;

                continue;
            }

            if ($argument === '--env') {
                $skipNext = true;

                continue;
            }

            if (str_starts_with($argument, '-')) {
                continue;
            }

            return $argument;
        }

        return null;
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Model::shouldBeStrict(! $this->app->isProduction());

        if ($this->app->isProduction()) {
            Model::preventLazyLoading();
            Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation): void {
                Log::warning('Attempted to lazy load relation.', [
                    'model' => $model::class,
                    'relation' => $relation,
                ]);
            });
        }

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): Password => Password::min(12)
            ->max(128)
            ->uncompromised(),
        );
    }
}
