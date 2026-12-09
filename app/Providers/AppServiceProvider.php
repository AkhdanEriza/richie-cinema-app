<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\ConfigGuard;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->bootConfigGuard();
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

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
