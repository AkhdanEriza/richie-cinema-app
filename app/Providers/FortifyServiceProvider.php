<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Support\AuditLogger;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Fortify::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/Register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('register', function (Request $request): array {
            $email = $request->input(Fortify::email());
            $normalizedEmail = is_string($email) ? Str::lower(trim($email)) : '';

            $limits = [
                Limit::perHour(5)->by('register-ip|'.(string) $request->ip()),
            ];

            if ($normalizedEmail !== '') {
                $emailHmac = $this->app->make(AuditLogger::class)->emailHmac($normalizedEmail);
                $limits[] = Limit::perHour(3)->by('register-email|'.$emailHmac);
            }

            return $limits;
        });

        RateLimiter::for('verification', function (Request $request): array {
            if ($request->isMethod('GET')) {
                return [
                    Limit::perHour(30)->by('verify-link-ip|'.(string) $request->ip()),
                ];
            }

            $authenticatedUser = $request->user();
            $email = $authenticatedUser !== null
                ? $authenticatedUser->email
                : $request->input(Fortify::email());
            $normalizedEmail = is_string($email) ? Str::lower(trim($email)) : '';

            $limits = [
                Limit::perHour(5)->by('verification-ip|'.(string) $request->ip()),
            ];

            if ($normalizedEmail !== '') {
                $emailHmac = $this->app->make(AuditLogger::class)->emailHmac($normalizedEmail);
                $limits[] = Limit::perMinute(1)->by('verification-email|'.$emailHmac);
            }

            return $limits;
        });
    }
}
