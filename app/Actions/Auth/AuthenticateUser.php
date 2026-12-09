<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\AuditCategory;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\LoginThrottle;
use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

final class AuthenticateUser
{
    private static ?string $dummyHash = null;

    private static ?string $dummyHashParamsKey = null;

    public function __construct(
        private readonly StatefulGuard $guard,
        private readonly LoginThrottle $loginThrottle,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $rawEmail = $request->input(Fortify::username(), '');
        $rawPassword = $request->input('password', '');

        $email = is_string($rawEmail) ? Str::lower(trim($rawEmail)) : '';
        $password = is_string($rawPassword) ? $rawPassword : '';
        $ip = (string) $request->ip();

        if (strlen($email) > 255 || mb_strlen($password) > 128) {
            throw ValidationException::withMessages([
                Fortify::username() => [trans('auth.failed')],
            ]);
        }

        $lockSeconds = $this->loginThrottle->pairLockRemainingSeconds($email, $ip);

        if ($lockSeconds > 0) {
            $this->auditLogger->log(
                category: AuditCategory::Auth,
                event: 'auth.login_throttled',
                request: $request,
                metadata: [
                    'email_hmac' => $this->auditLogger->emailHmac($email),
                    'layer' => 'pair_lockout',
                ],
            );

            $headers = ['Retry-After' => (string) $lockSeconds];
            $response = $request->wantsJson()
                ? response()->json(['message' => 'Terlalu banyak percobaan masuk. Coba lagi nanti.'], 429, $headers)
                : response('Terlalu banyak percobaan masuk. Coba lagi nanti.', 429, $headers);

            throw new HttpResponseException($response);
        }

        $user = $email !== '' ? User::query()->where('email', $email)->first() : null;

        if ($user !== null && $user->hasUsablePassword()) {
            $passwordValid = Hash::check($password, (string) $user->password);

            if ($passwordValid && config('hashing.rehash_on_login', true) && Hash::needsRehash((string) $user->password)) {
                $user->forceFill(['password' => $password])->save();
            }
        } else {
            Hash::check($password, $this->dummyArgon2idHash());
            $passwordValid = false;
        }

        if (! $passwordValid) {
            $this->loginThrottle->recordPairFailure($email, $ip);

            $this->auditLogger->log(
                category: AuditCategory::Auth,
                event: 'auth.login_failed',
                subjectType: User::class,
                subjectId: $user?->id,
                request: $request,
                metadata: [
                    'email_hmac' => $this->auditLogger->emailHmac($email),
                    'reason' => 'invalid_credentials',
                ],
            );

            throw ValidationException::withMessages([
                Fortify::username() => [trans('auth.failed')],
            ]);
        }

        if ($user->locked_at !== null) {
            $this->auditLogger->log(
                category: AuditCategory::Auth,
                event: 'auth.login_failed',
                actor: $user,
                subjectType: User::class,
                subjectId: $user->id,
                request: $request,
                metadata: [
                    'email_hmac' => $this->auditLogger->emailHmac($email),
                    'reason' => 'account_locked',
                ],
            );

            throw ValidationException::withMessages([
                Fortify::username() => ['Akun kamu dikunci. Hubungi pengelola.'],
            ]);
        }

        $remember = $user->role->allowsRememberMe() && $request->boolean('remember');

        if (Features::enabled(Features::twoFactorAuthentication()) && $user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put([
                'login.id' => $user->getKey(),
                'login.remember' => $remember,
                'auth.pending_remember' => $remember,
            ]);

            $this->loginThrottle->clearPair($email, $ip);

            TwoFactorAuthenticationChallenged::dispatch($user);

            return $request->wantsJson()
                ? response()->json(['two_factor' => true])
                : redirect()->route('two-factor.login');
        }

        if ($this->guard instanceof SessionGuard) {
            $this->guard->setRememberDuration(14 * 24 * 60);
        }

        $this->guard->login($user, $remember);
        $request->session()->regenerate();

        $now = now();
        $request->session()->put([
            'auth.logged_in_at' => $now->timestamp,
            'auth.last_activity_at' => $now->timestamp,
            'auth.session_issued_at_ms' => $now->getTimestampMs(),
            'auth.remembered' => $remember,
        ]);

        $this->loginThrottle->clearPair($email, $ip);

        $this->auditLogger->log(
            category: AuditCategory::Auth,
            event: 'auth.login_succeeded',
            actor: $user,
            subjectType: User::class,
            subjectId: $user->id,
            request: $request,
            metadata: [
                'method' => 'password',
            ],
        );

        return $next($request);
    }

    private function dummyArgon2idHash(): string
    {
        $memory = config('hashing.argon.memory');
        $time = config('hashing.argon.time');
        $threads = config('hashing.argon.threads');

        $paramsKey = sprintf(
            '%s|%s|%s',
            is_scalar($memory) ? (string) $memory : '',
            is_scalar($time) ? (string) $time : '',
            is_scalar($threads) ? (string) $threads : '',
        );

        if (self::$dummyHash === null || self::$dummyHashParamsKey !== $paramsKey) {
            self::$dummyHash = Hash::make(bin2hex(random_bytes(16)));
            self::$dummyHashParamsKey = $paramsKey;
        }

        return self::$dummyHash;
    }
}
