<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Auth\AuthenticateUser;
use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Enums\AuditCategory;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\TwoFactorLoginResponse;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\LoginThrottle;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Fortify::ignoreRoutes();

        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ThrottleRequests::shouldHashKeys(false);

        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->configureAuditEvents();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::authenticateThrough(static fn (): array => [
            AuthenticateUser::class,
        ]);
    }

    private function configureAuditEvents(): void
    {
        Event::listen(Logout::class, function (Logout $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            $request = request();

            if ($request->attributes->get('auth.skip_logout_audit') === true) {
                return;
            }

            $this->app->make(AuditLogger::class)->log(
                category: AuditCategory::Auth,
                event: 'auth.logout',
                actor: $event->user,
                subjectType: User::class,
                subjectId: $event->user->id,
                request: $request,
            );
        });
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

        RateLimiter::for('login', function (Request $request): array {
            $throttle = $this->app->make(LoginThrottle::class);
            $auditLogger = $this->app->make(AuditLogger::class);
            $rawEmail = $request->input(Fortify::username(), '');
            $email = is_string($rawEmail) ? Str::lower(trim($rawEmail)) : '';
            $ip = (string) $request->ip();

            $makeResponse = static function (Request $req, array $headers): Response {
                return $req->wantsJson()
                    ? response()->json(['message' => 'Terlalu banyak percobaan masuk. Coba lagi nanti.'], 429, $headers)
                    : response('Terlalu banyak percobaan masuk. Coba lagi nanti.', 429, $headers);
            };

            $limits = [
                Limit::perMinute(5)->by($throttle->pairKey($email, $ip))
                    ->response(static function (Request $req, array $headers) use ($auditLogger, $email, $makeResponse): Response {
                        $auditLogger->log(
                            category: AuditCategory::Auth,
                            event: 'auth.login_throttled',
                            request: $req,
                            metadata: [
                                'email_hmac' => $auditLogger->emailHmac($email),
                                'layer' => 'pair_minute',
                            ],
                        );

                        return $makeResponse($req, $headers);
                    }),
                Limit::perMinute(20)->by($throttle->ipKey($ip))
                    ->response(static function (Request $req, array $headers) use ($auditLogger, $email, $makeResponse): Response {
                        $auditLogger->log(
                            category: AuditCategory::Auth,
                            event: 'auth.login_throttled',
                            request: $req,
                            metadata: [
                                'email_hmac' => $auditLogger->emailHmac($email),
                                'layer' => 'ip_minute',
                            ],
                        );

                        return $makeResponse($req, $headers);
                    }),
            ];

            if ($email !== '') {
                $limits[] = Limit::perHour(30)->by($throttle->emailKey($email))
                    ->response(static function (Request $req, array $headers) use ($throttle, $email, $makeResponse): Response {
                        $throttle->handleEmailBurst($email, $req);

                        return $makeResponse($req, $headers);
                    });
            }

            return $limits;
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
