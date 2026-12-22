<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AuditCategory;
use App\Models\User;
use App\Rules\TicketCode;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

final class RateLimitCatalog
{
    /**
     * @var list<string>
     */
    public const ALL_LIMITERS = [
        'login',
        'register',
        'verification',
        'password-reset',
        'two-factor',
        'seat-polling',
        'hold-seats',
        'payment',
        'payment-status',
        'validate-ticket',
        'webhook',
        'search',
        'export',
        'csp-report',
        'admin-write',
        'global',
    ];

    /**
     * Public read/search/polling and CSP telemetry routes fail open when Redis is unavailable (OD-59).
     *
     * @var list<string>
     */
    public const FAIL_OPEN_LIMITERS = [
        'global',
        'search',
        'seat-polling',
        'csp-report',
    ];

    public static function shouldFailClosed(string $limiterName): bool
    {
        return ! in_array($limiterName, self::FAIL_OPEN_LIMITERS, true);
    }

    public static function register(Application $app): void
    {
        self::registerAuthLimiters($app);
        self::registerCatalogAndBookingLimiters();
        self::registerSystemAndAdminLimiters();
    }

    private static function registerAuthLimiters(Application $app): void
    {
        RateLimiter::for('two-factor', function (Request $request): array {
            if ($request->routeIs('two-factor.login.store')) {
                $sessionId = $request->hasSession() ? $request->session()->getId() : (string) $request->ip();
                $limits = [
                    Limit::perMinute(5)->by('two-factor-session|'.$sessionId),
                ];

                $loginId = $request->hasSession() ? $request->session()->get('login.id') : null;

                if (is_scalar($loginId) && (string) $loginId !== '') {
                    $limits[] = Limit::perHour(10)->by('two-factor-account|'.(string) $loginId);
                }

                return $limits;
            }

            $actorKey = self::actorKey($request);

            if ($request->routeIs('two-factor.confirm')) {
                return [
                    Limit::perMinute(10)->by('two-factor-confirm|'.$actorKey),
                ];
            }

            return [
                Limit::perMinute(20)->by('two-factor-manage|'.$actorKey),
            ];
        });

        RateLimiter::for('login', function (Request $request) use ($app): array {
            $throttle = $app->make(LoginThrottle::class);
            $auditLogger = $app->make(AuditLogger::class);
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

        RateLimiter::for('register', function (Request $request) use ($app): array {
            $email = $request->input(Fortify::email());
            $normalizedEmail = is_string($email) ? Str::lower(trim($email)) : '';

            $limits = [
                Limit::perHour(5)->by('register-ip|'.(string) $request->ip()),
            ];

            if ($normalizedEmail !== '') {
                $emailHmac = $app->make(AuditLogger::class)->emailHmac($normalizedEmail);
                $limits[] = Limit::perHour(3)->by('register-email|'.$emailHmac);
            }

            return $limits;
        });

        RateLimiter::for('verification', function (Request $request) use ($app): array {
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
                $emailHmac = $app->make(AuditLogger::class)->emailHmac($normalizedEmail);
                $limits[] = Limit::perMinute(1)->by('verification-email|'.$emailHmac);
            }

            return $limits;
        });

        RateLimiter::for('password-reset', function (Request $request) use ($app): array {
            $ip = (string) $request->ip();

            if ($request->isMethod('GET')) {
                return [
                    Limit::perHour(30)->by('password-reset-get-ip|'.$ip),
                ];
            }

            $rawEmail = $request->input(Fortify::email());
            $normalizedEmail = is_string($rawEmail) ? Str::lower(trim($rawEmail)) : '';
            $auditLogger = $app->make(AuditLogger::class);

            if ($request->routeIs('password.email')) {
                $limits = [
                    Limit::perHour(5)->by('password-reset-req-ip|'.$ip),
                ];

                if ($normalizedEmail !== '') {
                    $limits[] = Limit::perMinute(1)->by('password-reset-req-email|'.$auditLogger->emailHmac($normalizedEmail));
                }

                return $limits;
            }

            if ($request->routeIs('password.update')) {
                $limits = [
                    Limit::perHour(10)->by('password-reset-sub-ip|'.$ip),
                ];

                if ($normalizedEmail !== '') {
                    $limits[] = Limit::perMinute(5)->by('password-reset-sub-email|'.$auditLogger->emailHmac($normalizedEmail));
                }

                return $limits;
            }

            return [
                Limit::perHour(10)->by('password-reset-other-ip|'.$ip),
            ];
        });
    }

    private static function registerCatalogAndBookingLimiters(): void
    {
        RateLimiter::for('seat-polling', fn (Request $request): Limit => Limit::perMinute(30)->by('seat-polling|'.self::actorKey($request)));

        RateLimiter::for('hold-seats', function (Request $request): array {
            $limits = [
                Limit::perMinute(30)->by('hold-seats-ip|'.(string) $request->ip()),
            ];

            $user = $request->user();

            if ($user instanceof User) {
                $limits[] = Limit::perMinute(10)->by('hold-seats-user|'.$user->ulid);
            }

            return $limits;
        });

        RateLimiter::for('payment', fn (Request $request): Limit => Limit::perMinute(10)->by('payment|'.self::actorKey($request)));

        RateLimiter::for('payment-status', fn (Request $request): Limit => Limit::perMinute(40)->by('payment-status|'.self::actorKey($request)));

        RateLimiter::for('validate-ticket', function (Request $request): array {
            $actorKey = self::actorKey($request);
            $limits = [
                Limit::perMinute(30)->by('validate-ticket|'.$actorKey),
            ];

            $normalized = InputNormalizer::ticketInput($request->input('value'));

            if ($normalized !== null && TicketCode::isValid($normalized)) {
                $manualFailLimit = max(1, (int) config('richie_cinema.ticket_manual_fail_limit_per_minute', 10));

                $limits[] = Limit::perMinute($manualFailLimit)
                    ->by('validate-ticket-manual-fail|'.$actorKey)
                    ->after(static fn (Response $response): bool => Context::pullHidden('_richie_manual_code_not_found') === true);
            }

            return $limits;
        });

        RateLimiter::for('search', fn (Request $request): Limit => Limit::perMinute(60)->by('search|'.(string) $request->ip()));
    }

    private static function registerSystemAndAdminLimiters(): void
    {
        RateLimiter::for('webhook', fn (Request $request): Limit => Limit::perMinute(120)->by('webhook|'.(string) $request->ip()));

        RateLimiter::for('export', fn (Request $request): Limit => Limit::perMinute(5)->by('export|'.self::actorKey($request)));

        RateLimiter::for('csp-report', fn (Request $request): Limit => Limit::perMinute(60)->by('csp-report|'.(string) $request->ip()));

        RateLimiter::for('admin-write', fn (Request $request): Limit => Limit::perMinute(60)->by('admin-write|'.self::actorKey($request)));

        RateLimiter::for('global', fn (Request $request): Limit => Limit::perMinute(300)->by('global|'.(string) $request->ip()));
    }

    private static function actorKey(Request $request): string
    {
        $user = $request->user();

        return $user instanceof User
            ? 'user|'.$user->ulid
            : 'ip|'.(string) $request->ip();
    }
}
