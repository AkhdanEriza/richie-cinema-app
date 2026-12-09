<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\LoginBurstAlertNotification;
use App\Support\AuditLogger;
use App\Support\LoginThrottle;
use App\Support\SafeRedirect;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    Cache::flush();
});

test('login screen can be rendered with no-store header', function (): void {
    $response = $this->get(route('login'));

    $response->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('users authenticate, regenerate session, log audit, and redirect by role', function (): void {
    $customer = User::factory()->create();
    $validator = User::factory()->withRole(UserRole::Validator)->create();
    $adminWithout2fa = User::factory()->withRole(UserRole::CinemaAdmin)->create();
    $adminWith2fa = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();

    $this->get(route('login'));
    $beforeSessionId = session()->getId();

    $customerResponse = $this->post(route('login.store'), [
        'email' => strtoupper($customer->email),
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($customer);
    $customerResponse->assertRedirect(route('home', absolute: false));
    expect(session()->getId())->not->toBe($beforeSessionId);

    $audit = AuditLog::query()
        ->where('event', 'auth.login_succeeded')
        ->where('actor_user_id', $customer->id)
        ->latest('id')
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Auth);

    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => $validator->email,
        'password' => 'password',
    ])->assertRedirect('/validator');
    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => $adminWithout2fa->email,
        'password' => 'password',
    ])->assertRedirect(route('settings.two-factor.show', absolute: false));
    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => $adminWith2fa->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
})->group('T-AU-08', 'T-AU-20');

test('session id changes after completing two factor challenge', function (): void {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    $secret = app(Google2FA::class)->generateSecretKey();
    $admin = User::factory()->withRole(UserRole::CinemaAdmin)->create([
        'two_factor_secret' => encrypt($secret),
        'two_factor_recovery_codes' => encrypt(json_encode(['rec-1'])),
        'two_factor_confirmed_at' => now(),
    ]);

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $challengeSessionId = session()->getId();

    $response = $this->post(route('two-factor.login.store'), [
        'code' => app(Google2FA::class)->getCurrentOtp($secret),
    ]);

    $this->assertAuthenticatedAs($admin);
    $response->assertRedirect('/admin');
    expect(session()->getId())->not->toBe($challengeSessionId);
})->group('T-AU-20');

test('non-existent email and wrong password return identical error status and message', function (): void {
    $user = User::factory()->create();

    $missingResponse = $this->from(route('login'))->post(route('login.store'), [
        'email' => 'tidak-ada@example.com',
        'password' => 'salah-sekali-123',
    ]);

    $wrongPasswordResponse = $this->from(route('login'))->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'salah-sekali-123',
    ]);

    $this->assertGuest();

    expect($missingResponse->getStatusCode())->toBe($wrongPasswordResponse->getStatusCode())
        ->and($missingResponse->headers->get('Location'))->toBe($wrongPasswordResponse->headers->get('Location'));

    $missingResponse->assertSessionHasErrors(['email' => 'Email atau password salah.']);
    $wrongPasswordResponse->assertSessionHasErrors(['email' => 'Email atau password salah.']);
})->group('T-AU-09');

test('login always computes dummy argon2id hash when account does not exist', function (): void {
    $realHash = app('hash');
    $hashSpy = Mockery::mock($realHash);
    $this->app->instance('hash', $hashSpy);
    Hash::clearResolvedInstance('hash');

    $hashSpy->shouldReceive('check')
        ->once()
        ->withArgs(static fn (string $plain, string $hashed): bool => $plain === 'password-uji-123' && str_starts_with($hashed, '$argon2id$'))
        ->andReturnUsing(static fn (string $value, string $hashedValue, array $options = []): bool => $realHash->check($value, $hashedValue, $options));

    $this->post(route('login.store'), [
        'email' => 'belum-ada@example.com',
        'password' => 'password-uji-123',
    ])->assertSessionHasErrors(['email' => 'Email atau password salah.']);
})->group('T-AU-10');

test('locked account reveals lock notice only after valid password', function (): void {
    $locked = User::factory()->locked()->create();

    $this->post(route('login.store'), [
        'email' => $locked->email,
        'password' => 'password-salah-123',
    ])->assertSessionHasErrors(['email' => 'Email atau password salah.']);

    $this->assertGuest();

    $this->post(route('login.store'), [
        'email' => $locked->email,
        'password' => 'password',
    ])->assertSessionHasErrors(['email' => 'Akun kamu dikunci. Hubungi pengelola.']);

    $this->assertGuest();
})->group('T-AU-11');

test('login throttles after five attempts per minute on same email and ip', function (): void {
    $user = User::factory()->create();

    for ($i = 1; $i <= 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.60.0.1'])
            ->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'salah-sekali-123',
            ])
            ->assertSessionHasErrors('email');
    }

    $throttled = $this->withServerVariables(['REMOTE_ADDR' => '10.60.0.1'])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'salah-sekali-123',
        ]);

    $throttled->assertTooManyRequests();
    expect($throttled->headers->has('Retry-After'))->toBeTrue();
})->group('T-AU-12');

test('ten consecutive failures lock the email and ip pair for fifteen minutes', function (): void {
    $user = User::factory()->create();
    $throttle = app(LoginThrottle::class);

    for ($i = 1; $i <= 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.70.0.1'])
            ->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'salah-sekali-123',
            ])
            ->assertSessionHasErrors('email');
    }

    $this->travel(65)->seconds();
    RateLimiter::clear('login:'.$throttle->pairKey($user->email, '10.70.0.1'));

    for ($i = 6; $i <= 10; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.70.0.1'])
            ->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'salah-sekali-123',
            ])
            ->assertSessionHasErrors('email');
    }

    $this->travel(65)->seconds();
    RateLimiter::clear('login:'.$throttle->pairKey($user->email, '10.70.0.1'));

    $lockedResponse = $this->withServerVariables(['REMOTE_ADDR' => '10.70.0.1'])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

    $lockedResponse->assertTooManyRequests();
    expect((int) $lockedResponse->headers->get('Retry-After'))->toBeGreaterThan(60);
    $this->assertGuest();

    $this->travel(16)->minutes();
    RateLimiter::clear('login:'.$throttle->pairKey($user->email, '10.70.0.1'));

    $this->withServerVariables(['REMOTE_ADDR' => '10.70.0.1'])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])
        ->assertRedirect(route('home', absolute: false));

    $this->assertAuthenticatedAs($user);
})->group('T-AU-13');

test('distributed login attempts against one email trigger hourly limit and single burst alert', function (): void {
    Notification::fake();

    $user = User::factory()->create([
        'email' => 'korban@example.com',
    ]);

    for ($i = 1; $i <= 30; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.80.0.{$i}"])
            ->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'salah-sekali-123',
            ])
            ->assertSessionHasErrors('email');
    }

    $burst1 = $this->withServerVariables(['REMOTE_ADDR' => '10.80.0.31'])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'salah-sekali-123',
        ]);

    $burst2 = $this->withServerVariables(['REMOTE_ADDR' => '10.80.0.32'])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'salah-sekali-123',
        ]);

    $burst1->assertTooManyRequests();
    $burst2->assertTooManyRequests();

    Notification::assertSentToTimes($user, LoginBurstAlertNotification::class, 1);
    Notification::assertSentTo($user, LoginBurstAlertNotification::class, function (LoginBurstAlertNotification $notification): bool {
        return $notification instanceof ShouldQueue;
    });

    $burstAudit = AuditLog::query()
        ->where('event', 'security.login_burst_detected')
        ->first();

    expect($burstAudit)->not->toBeNull()
        ->and($burstAudit?->category)->toBe(AuditCategory::Security)
        ->and($burstAudit?->metadata)->toBe([
            'email_hmac' => app(AuditLogger::class)->emailHmac('korban@example.com'),
        ]);
})->group('T-AU-14');

test('external intended urls are ignored while internal intended urls are honored', function (): void {
    $customer = User::factory()->create();

    $this->withSession(['url.intended' => 'https://evil.example/phish'])
        ->post(route('login.store'), [
            'email' => $customer->email,
            'password' => 'password',
        ])
        ->assertRedirect(route('home', absolute: false));

    $this->post(route('logout'));

    $this->withSession(['url.intended' => '//evil.example/protocol-relative'])
        ->post(route('login.store'), [
            'email' => $customer->email,
            'password' => 'password',
        ])
        ->assertRedirect(route('home', absolute: false));

    $this->post(route('logout'));

    $this->withSession(['url.intended' => '/\\evil.example/backslash'])
        ->post(route('login.store'), [
            'email' => $customer->email,
            'password' => 'password',
        ])
        ->assertRedirect(route('home', absolute: false));

    $this->post(route('logout'));

    $this->withSession(['url.intended' => '/dashboard'])
        ->post(route('login.store'), [
            'email' => $customer->email,
            'password' => 'password',
        ])
        ->assertRedirect('/dashboard');

    $safeRedirect = app(SafeRedirect::class);
    $httpsRequest = HttpRequest::create('https://app.example/login', 'GET');

    expect($safeRedirect->isSafeInternalUrl('https://app.example/dashboard', $httpsRequest))->toBeTrue()
        ->and($safeRedirect->isSafeInternalUrl('https://app.example:443/dashboard', $httpsRequest))->toBeTrue()
        ->and($safeRedirect->isSafeInternalUrl('http://app.example/dashboard', $httpsRequest))->toBeFalse()
        ->and($safeRedirect->isSafeInternalUrl('https://app.example:8443/dashboard', $httpsRequest))->toBeFalse()
        ->and($safeRedirect->isSafeInternalUrl('/\\evil.example', $httpsRequest))->toBeFalse();
})->group('T-AU-15');

test('burst alert remains retryable if enqueue fails without repeating burst security audit', function (): void {
    $user = User::factory()->create([
        'email' => 'burst-retry@example.com',
    ]);

    $sentCount = 0;
    $attempts = 0;

    Notification::swap(new class($attempts, $sentCount) implements NotificationDispatcher
    {
        public function __construct(
            private int &$attempts,
            private int &$sentCount,
        ) {}

        public function send(mixed $notifiables, mixed $notification): void
        {
            $this->attempts++;

            if ($this->attempts === 1) {
                throw new RuntimeException('Queue connection lost');
            }

            $this->sentCount++;
        }

        public function sendNow(mixed $notifiables, mixed $notification, ?array $channels = null): void
        {
            $this->send($notifiables, $notification);
        }
    });

    for ($i = 1; $i <= 30; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.81.0.{$i}"])
            ->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'salah-sekali-123',
            ])
            ->assertSessionHasErrors('email');
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.81.0.31'])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'salah-sekali-123',
        ])
        ->assertTooManyRequests();

    expect($attempts)->toBe(1)
        ->and($sentCount)->toBe(0)
        ->and(AuditLog::query()->where('event', 'security.login_burst_detected')->count())->toBe(1);

    $this->withServerVariables(['REMOTE_ADDR' => '10.81.0.32'])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'salah-sekali-123',
        ])
        ->assertTooManyRequests();

    expect($attempts)->toBe(2)
        ->and($sentCount)->toBe(1)
        ->and(AuditLog::query()->where('event', 'security.login_burst_detected')->count())->toBe(1);

    $this->withServerVariables(['REMOTE_ADDR' => '10.81.0.33'])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'salah-sekali-123',
        ])
        ->assertTooManyRequests();

    expect($attempts)->toBe(2)
        ->and($sentCount)->toBe(1)
        ->and(AuditLog::query()->where('event', 'security.login_burst_detected')->count())->toBe(1);
})->group('T-AU-14');

test('remember me is ignored for staff and enabled for customers', function (): void {
    $staff = User::factory()->withRole(UserRole::Validator)->create();
    $customer = User::factory()->create();

    $staffResponse = $this->post(route('login.store'), [
        'email' => $staff->email,
        'password' => 'password',
        'remember' => true,
    ]);

    $this->assertAuthenticatedAs($staff);
    $staffCookieNames = array_map(static fn ($cookie): string => $cookie->getName(), $staffResponse->headers->getCookies());
    expect(array_filter($staffCookieNames, static fn (string $name): bool => str_starts_with($name, 'remember_web_')))->toBeEmpty();

    $this->post(route('logout'));

    $customerResponse = $this->post(route('login.store'), [
        'email' => $customer->email,
        'password' => 'password',
        'remember' => true,
    ]);

    $this->assertAuthenticatedAs($customer);
    $customerCookieNames = array_map(static fn ($cookie): string => $cookie->getName(), $customerResponse->headers->getCookies());
    expect(array_filter($customerCookieNames, static fn (string $name): bool => str_starts_with($name, 'remember_web_')))->not->toBeEmpty();
})->group('T-AU-16');

test('logout rejects GET and invalidates session on POST', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/logout')->assertMethodNotAllowed();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));
    $this->assertGuest();

    $audit = AuditLog::query()
        ->where('event', 'auth.logout')
        ->where('actor_user_id', $user->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Auth);
})->group('T-AU-23');

test('write requests without csrf token return 419 when csrf verification is active', function (): void {
    $this->app->instance('env', 'local');

    try {
        $response = $this->post(route('login.store'), [
            'email' => 'csrf@example.com',
            'password' => 'rahasia aman banget',
        ]);

        $response->assertStatus(419);
    } finally {
        $this->app->instance('env', 'testing');
    }
})->group('T-AU-24');

test('password is automatically rehashed on login when argon2id parameters increase', function (): void {
    $legacyHash = password_hash('password', PASSWORD_ARGON2ID, [
        'memory_cost' => 512,
        'time_cost' => 1,
        'threads' => 1,
    ]);

    $user = User::factory()->create([
        'password' => $legacyHash,
    ]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('home', absolute: false));

    $user->refresh();

    expect($user->password)->not->toBe($legacyHash)
        ->and(Hash::needsRehash((string) $user->password))->toBeFalse();
});
