<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\User;
use App\Support\RateLimitCatalog;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    Cache::flush();
});

function createFailingRedisRateLimiter(): CacheRateLimiter
{
    $failingStore = new class implements Store
    {
        public function get($key): never
        {
            throw new RedisException('Connection refused');
        }

        public function many(array $keys): never
        {
            throw new RedisException('Connection refused');
        }

        public function put($key, $value, $seconds): never
        {
            throw new RedisException('Connection refused');
        }

        public function putMany(array $values, $seconds): never
        {
            throw new RedisException('Connection refused');
        }

        public function increment($key, $value = 1): never
        {
            throw new RedisException('Connection refused');
        }

        public function decrement($key, $value = 1): never
        {
            throw new RedisException('Connection refused');
        }

        public function forever($key, $value): never
        {
            throw new RedisException('Connection refused');
        }

        public function touch($key, $seconds): never
        {
            throw new RedisException('Connection refused');
        }

        public function forget($key): never
        {
            throw new RedisException('Connection refused');
        }

        public function flush(): never
        {
            throw new RedisException('Connection refused');
        }

        public function getPrefix(): string
        {
            return 'richie_test_';
        }
    };

    return new CacheRateLimiter(new Repository($failingStore));
}

function registerSyntheticThrottleRoutes(): void
{
    Route::middleware(['web', 'throttle:seat-polling'])->get('/_test/rate-limit/seat-polling', static fn (): string => 'ok');
    Route::middleware(['web', 'throttle:hold-seats'])->post('/_test/rate-limit/hold-seats', static fn (): string => 'ok');
    Route::middleware(['web', 'throttle:payment'])->post('/_test/rate-limit/payment', static fn (): string => 'ok');
    Route::middleware(['web', 'throttle:payment-status'])->get('/_test/rate-limit/payment-status', static fn (): string => 'ok');
    Route::middleware(['web', 'throttle:validate-ticket'])->post('/_test/rate-limit/validate-ticket', static fn (): string => 'ok');
    Route::middleware(['throttle:webhook'])->post('/_test/rate-limit/webhook', static fn (): string => 'ok');
    Route::middleware(['web', 'throttle:search'])->get('/_test/rate-limit/search', static fn (): string => 'ok');
    Route::middleware(['web', 'throttle:export'])->get('/_test/rate-limit/export', static fn (): string => 'ok');
    Route::middleware(['throttle:csp-report'])->post('/_test/rate-limit/csp-report', static fn (): string => 'ok');
    Route::middleware(['web', 'throttle:admin-write'])->post('/_test/rate-limit/admin-write', static fn (): string => 'ok');
}

it('enforces all 16 catalog rate limiters with 429 and Retry-After header', function (): void {
    expect(RateLimitCatalog::ALL_LIMITERS)->toHaveCount(16);

    foreach (RateLimitCatalog::ALL_LIMITERS as $name) {
        expect(RateLimiter::limiter($name))->not->toBeNull();
    }

    registerSyntheticThrottleRoutes();

    $customer = User::factory()->withRole(UserRole::Customer)->create();
    $validator = User::factory()->withRole(UserRole::Validator)->create();
    $admin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();

    // 1. login (5/min per email+IP pair)
    for ($i = 1; $i <= 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.80.0.1'])
            ->post(route('login.store'), [
                'email' => $customer->email,
                'password' => 'wrong-password-123',
            ])
            ->assertSessionHasErrors('email');
    }

    $loginBlocked = $this->withServerVariables(['REMOTE_ADDR' => '10.80.0.1'])
        ->post(route('login.store'), [
            'email' => $customer->email,
            'password' => 'wrong-password-123',
        ]);
    $loginBlocked->assertTooManyRequests();
    expect((int) $loginBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 2. register (3/hour per email)
    for ($i = 1; $i <= 3; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.80.0.'.$i])
            ->post(route('register.store'), [
                'name' => 'Rina Putri',
                'email' => 'rate-register@example.com',
                'password' => 'bintang-malam-cikarang-2026',
                'password_confirmation' => 'bintang-malam-cikarang-2026',
            ]);
    }

    $registerBlocked = $this->withServerVariables(['REMOTE_ADDR' => '10.80.0.4'])
        ->post(route('register.store'), [
            'name' => 'Rina Putri',
            'email' => 'rate-register@example.com',
            'password' => 'bintang-malam-cikarang-2026',
            'password_confirmation' => 'bintang-malam-cikarang-2026',
        ]);
    $registerBlocked->assertTooManyRequests();
    expect((int) $registerBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 3. verification (1/min per email)
    $this->withServerVariables(['REMOTE_ADDR' => '10.80.1.1'])
        ->post(route('verification.send'), ['email' => $customer->email]);
    $verificationBlocked = $this->withServerVariables(['REMOTE_ADDR' => '10.80.1.2'])
        ->post(route('verification.send'), ['email' => $customer->email]);
    $verificationBlocked->assertTooManyRequests();
    expect((int) $verificationBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 4. password-reset (1/min per email)
    $this->withServerVariables(['REMOTE_ADDR' => '10.80.2.1'])
        ->post(route('password.email'), ['email' => $customer->email]);
    $resetBlocked = $this->withServerVariables(['REMOTE_ADDR' => '10.80.2.2'])
        ->post(route('password.email'), ['email' => $customer->email]);
    $resetBlocked->assertTooManyRequests();
    expect((int) $resetBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 5. two-factor (5/min per session)
    $secret = app(Google2FA::class)->generateSecretKey();
    $adminWithSecret = User::factory()->withRole(UserRole::SuperAdmin)->create([
        'two_factor_secret' => encrypt($secret),
        'two_factor_recovery_codes' => encrypt(json_encode(['rec-1'])),
        'two_factor_confirmed_at' => now(),
    ]);
    $sessionCookieName = (string) config('session.cookie');

    $twoFactorLoginInit = $this->withServerVariables(['REMOTE_ADDR' => '10.80.3.1'])
        ->post(route('login.store'), [
            'email' => $adminWithSecret->email,
            'password' => 'password',
        ]);
    $twoFactorLoginInit->assertRedirect(route('two-factor.login'));
    $twoFactorSessionCookie = (string) $twoFactorLoginInit->getCookie($sessionCookieName)?->getValue();

    for ($i = 1; $i <= 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.80.3.1'])
            ->withCookie($sessionCookieName, $twoFactorSessionCookie)
            ->post(route('two-factor.login.store'), ['code' => '000000']);
    }

    $twoFactorBlocked = $this->withServerVariables(['REMOTE_ADDR' => '10.80.3.1'])
        ->withCookie($sessionCookieName, $twoFactorSessionCookie)
        ->post(route('two-factor.login.store'), ['code' => '000000']);
    $twoFactorBlocked->assertTooManyRequests();
    expect((int) $twoFactorBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 6. seat-polling (30/min)
    for ($i = 0; $i < 29; $i++) {
        RateLimiter::hit('seat-polling:seat-polling|ip|10.80.4.1', 60);
    }
    $this->withServerVariables(['REMOTE_ADDR' => '10.80.4.1'])->get('/_test/rate-limit/seat-polling')->assertOk();
    $seatPollingBlocked = $this->withServerVariables(['REMOTE_ADDR' => '10.80.4.1'])->get('/_test/rate-limit/seat-polling');
    $seatPollingBlocked->assertTooManyRequests();
    expect((int) $seatPollingBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 7. hold-seats (10/min per user, 30/min per IP)
    for ($i = 0; $i < 9; $i++) {
        RateLimiter::hit('hold-seats:hold-seats-user|'.$customer->ulid, 60);
    }
    $this->actingAs($customer)
        ->withServerVariables(['REMOTE_ADDR' => '10.80.5.1'])
        ->post('/_test/rate-limit/hold-seats')
        ->assertOk();
    $holdSeatsBlocked = $this->actingAs($customer)
        ->withServerVariables(['REMOTE_ADDR' => '10.80.5.2'])
        ->post('/_test/rate-limit/hold-seats');
    $holdSeatsBlocked->assertTooManyRequests();
    expect((int) $holdSeatsBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 8. payment (10/min per user)
    for ($i = 0; $i < 9; $i++) {
        RateLimiter::hit('payment:payment|user|'.$customer->ulid, 60);
    }
    $this->actingAs($customer)->post('/_test/rate-limit/payment')->assertOk();
    $paymentBlocked = $this->actingAs($customer)->post('/_test/rate-limit/payment');
    $paymentBlocked->assertTooManyRequests();
    expect((int) $paymentBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 9. payment-status (40/min per user)
    for ($i = 0; $i < 39; $i++) {
        RateLimiter::hit('payment-status:payment-status|user|'.$customer->ulid, 60);
    }
    $this->actingAs($customer)->get('/_test/rate-limit/payment-status')->assertOk();
    $paymentStatusBlocked = $this->actingAs($customer)->get('/_test/rate-limit/payment-status');
    $paymentStatusBlocked->assertTooManyRequests();
    expect((int) $paymentStatusBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 10. validate-ticket (30/min per user)
    for ($i = 0; $i < 29; $i++) {
        RateLimiter::hit('validate-ticket:validate-ticket|user|'.$validator->ulid, 60);
    }
    $this->actingAs($validator)->post('/_test/rate-limit/validate-ticket')->assertOk();
    $validateBlocked = $this->actingAs($validator)->post('/_test/rate-limit/validate-ticket');
    $validateBlocked->assertTooManyRequests();
    expect((int) $validateBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 11. webhook (120/min per IP)
    for ($i = 0; $i < 119; $i++) {
        RateLimiter::hit('webhook:webhook|10.80.6.1', 60);
    }
    $this->withServerVariables(['REMOTE_ADDR' => '10.80.6.1'])->post('/_test/rate-limit/webhook')->assertOk();
    $webhookBlocked = $this->withServerVariables(['REMOTE_ADDR' => '10.80.6.1'])->post('/_test/rate-limit/webhook');
    $webhookBlocked->assertTooManyRequests();
    expect((int) $webhookBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 12. search (60/min per IP)
    for ($i = 0; $i < 59; $i++) {
        RateLimiter::hit('search:search|10.80.7.1', 60);
    }
    $this->withServerVariables(['REMOTE_ADDR' => '10.80.7.1'])->get('/_test/rate-limit/search')->assertOk();
    $searchBlocked = $this->withServerVariables(['REMOTE_ADDR' => '10.80.7.1'])->get('/_test/rate-limit/search');
    $searchBlocked->assertTooManyRequests();
    expect((int) $searchBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 13. export (5/min per user)
    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($admin)->get('/_test/rate-limit/export')->assertOk();
    }
    $exportBlocked = $this->actingAs($admin)->get('/_test/rate-limit/export');
    $exportBlocked->assertTooManyRequests();
    expect((int) $exportBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 14. csp-report (60/min per IP)
    for ($i = 0; $i < 59; $i++) {
        RateLimiter::hit('csp-report:csp-report|10.80.8.1', 60);
    }
    $this->withServerVariables(['REMOTE_ADDR' => '10.80.8.1'])->post('/_test/rate-limit/csp-report')->assertOk();
    $cspBlocked = $this->withServerVariables(['REMOTE_ADDR' => '10.80.8.1'])->post('/_test/rate-limit/csp-report');
    $cspBlocked->assertTooManyRequests();
    expect((int) $cspBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 15. admin-write (60/min per user)
    for ($i = 0; $i < 59; $i++) {
        RateLimiter::hit('admin-write:admin-write|user|'.$admin->ulid, 60);
    }
    $this->actingAs($admin)->post('/_test/rate-limit/admin-write')->assertOk();
    $adminWriteBlocked = $this->actingAs($admin)->post('/_test/rate-limit/admin-write');
    $adminWriteBlocked->assertTooManyRequests();
    expect((int) $adminWriteBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 16. global (300/min per IP)
    for ($i = 0; $i < 299; $i++) {
        RateLimiter::hit('global:global|10.80.9.1', 60);
    }
    $this->withServerVariables(['REMOTE_ADDR' => '10.80.9.1'])->get(route('home'))->assertOk();
    $globalBlocked = $this->withServerVariables(['REMOTE_ADDR' => '10.80.9.1'])->get(route('home'));
    $globalBlocked->assertTooManyRequests();
    expect((int) $globalBlocked->headers->get('Retry-After'))->toBeGreaterThan(0);
})->group('T-SC-03');

it('fails closed with 503 and Retry-After when Redis is unavailable on critical endpoints', function (): void {
    registerSyntheticThrottleRoutes();

    /** @var list<array{level: string, message: string, context: array<string, mixed>}> $logs */
    $logs = [];
    Log::listen(function (MessageLogged $event) use (&$logs): void {
        $logs[] = [
            'level' => $event->level,
            'message' => $event->message,
            'context' => $event->context,
        ];
    });

    $failingLimiter = createFailingRedisRateLimiter();
    $this->app->instance(CacheRateLimiter::class, $failingLimiter);
    RateLimiter::swap($failingLimiter);
    RateLimitCatalog::register($this->app);

    $user = User::factory()->withRole(UserRole::Customer)->create();

    $loginResponse = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);
    $loginResponse->assertServiceUnavailable();
    expect($loginResponse->headers->get('Retry-After'))->toBe('60');

    $twoFactorResponse = $this->post(route('two-factor.login.store'), ['code' => '123456']);
    $twoFactorResponse->assertServiceUnavailable();
    expect($twoFactorResponse->headers->get('Retry-After'))->toBe('60');

    $paymentResponse = $this->actingAs($user)->post('/_test/rate-limit/payment');
    $paymentResponse->assertServiceUnavailable();
    expect($paymentResponse->headers->get('Retry-After'))->toBe('60');

    $webhookResponse = $this->post('/_test/rate-limit/webhook');
    $webhookResponse->assertServiceUnavailable();
    expect($webhookResponse->headers->get('Retry-After'))->toBe('60');

    $validateResponse = $this->actingAs($user)->post('/_test/rate-limit/validate-ticket');
    $validateResponse->assertServiceUnavailable();
    expect($validateResponse->headers->get('Retry-After'))->toBe('60');

    $exportResponse = $this->actingAs($user)->get('/_test/rate-limit/export');
    $exportResponse->assertServiceUnavailable();
    expect($exportResponse->headers->get('Retry-After'))->toBe('60');

    $storeWarnings = array_values(array_filter(
        $logs,
        static fn (array $entry): bool => $entry['message'] === 'rate_limiter.store_unavailable'
            && $entry['level'] === 'warning'
            && ($entry['context']['policy'] ?? null) === 'fail_closed',
    ));

    expect($storeWarnings)->toHaveCount(6);
})->group('T-SC-04');

it('fails open with 200 and warning log when Redis is unavailable on public read routes', function (): void {
    registerSyntheticThrottleRoutes();

    /** @var list<array{level: string, message: string, context: array<string, mixed>}> $logs */
    $logs = [];
    Log::listen(function (MessageLogged $event) use (&$logs): void {
        $logs[] = [
            'level' => $event->level,
            'message' => $event->message,
            'context' => $event->context,
        ];
    });

    $failingLimiter = createFailingRedisRateLimiter();
    $this->app->instance(CacheRateLimiter::class, $failingLimiter);
    RateLimiter::swap($failingLimiter);
    RateLimitCatalog::register($this->app);

    $this->get(route('home'))->assertOk();
    $this->get('/_test/rate-limit/search')->assertOk();
    $this->get('/_test/rate-limit/seat-polling')->assertOk();

    $failOpenWarnings = array_values(array_filter(
        $logs,
        static fn (array $entry): bool => $entry['message'] === 'rate_limiter.store_unavailable'
            && $entry['level'] === 'warning'
            && ($entry['context']['policy'] ?? null) === 'fail_open',
    ));

    expect($failOpenWarnings)->toHaveCount(3);
})->group('T-SC-05');

it('does not swallow non-store application exceptions inside throttled routes', function (): void {
    Route::middleware(['web', 'throttle:global'])->get('/_test/rate-limit/boom', static function (Request $request): never {
        throw new RuntimeException('Unexpected domain failure');
    });

    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/_test/rate-limit/boom'))
        ->toThrow(RuntimeException::class, 'Unexpected domain failure');
})->group('T-SC-04');
