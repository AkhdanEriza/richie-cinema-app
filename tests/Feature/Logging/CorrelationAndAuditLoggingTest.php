<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Enums\OperationalEvent;
use App\Enums\UserRole;
use App\Logging\OperationalLogger;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\ConfigGuard;
use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use PragmaRX\Google2FA\Google2FA;

/**
 * @return array{appLogPath: string, securityLogPath: string, tempDir: string}
 */
function setupIsolatedJsonLogChannels(): array
{
    $tempDir = sys_get_temp_dir().'/richie-corr-test-'.bin2hex(random_bytes(8));
    mkdir($tempDir, 0775, true);

    $appLogPath = $tempDir.'/app.log';
    $securityLogPath = $tempDir.'/security.log';

    config([
        'logging.default' => 'stack',
        'logging.channels.stack.channels' => ['app'],
        'logging.channels.app.handler_with.stream' => $appLogPath,
        'logging.channels.security.channels' => ['security_stderr'],
        'logging.channels.security_stderr.handler_with.stream' => $securityLogPath,
    ]);

    foreach (['stack', 'app', 'security', 'security_stderr', 'security_file', 'single', 'daily'] as $channel) {
        Log::forgetChannel($channel);
    }

    return [
        'appLogPath' => $appLogPath,
        'securityLogPath' => $securityLogPath,
        'tempDir' => $tempDir,
    ];
}

function teardownIsolatedJsonLogChannels(?string $tempDir): void
{
    foreach (['stack', 'app', 'security', 'security_stderr', 'security_file', 'single', 'daily'] as $channel) {
        Log::forgetChannel($channel);
    }

    Context::flush();

    if ($tempDir === null || ! is_dir($tempDir)) {
        return;
    }

    $files = glob($tempDir.'/*');
    if (is_array($files)) {
        foreach ($files as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    @rmdir($tempDir);
}

/**
 * @return list<array<string, mixed>>
 */
function parseJsonLines(string $path): array
{
    if (! is_file($path)) {
        return [];
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (! is_array($lines)) {
        return [];
    }

    $records = [];

    foreach ($lines as $line) {
        $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        expect($decoded)->toBeArray();
        $records[] = $decoded;
    }

    return $records;
}

beforeEach(function (): void {
    Cache::flush();
});

afterEach(function (): void {
    teardownIsolatedJsonLogChannels($this->corrTempDir ?? null);
    $this->corrTempDir = null;
});

it('propagates request_id consistently from HTTP request through Redis queued job to audit log', function (): void {
    $paths = setupIsolatedJsonLogChannels();
    $this->corrTempDir = $paths['tempDir'];

    $queueName = 'logging-test-'.bin2hex(random_bytes(4));
    $nginxRequestId = 'nginxJobCorr0123456789abcdef';
    $user = User::factory()->withRole(UserRole::Customer)->create();

    Route::post('/_test-dispatch-correlated-job', static function () use ($queueName, $user): string {
        $userId = $user->id;

        dispatch(static function () use ($userId): void {
            $actor = User::query()->findOrFail($userId);

            Log::info('queue.correlated_job_executed', [
                'user_ulid' => $actor->ulid,
            ]);

            app(AuditLogger::class)->log(
                category: AuditCategory::Data,
                event: 'data.job_correlated_action',
                actor: $actor,
                subjectType: User::class,
                subjectId: $actor->id,
                metadata: ['source' => 'redis_worker'],
            );
        })->onConnection('redis')->onQueue($queueName);

        return 'queued';
    });

    try {
        $response = $this->actingAs($user)
            ->withServerVariables(['NGINX_REQUEST_ID' => $nginxRequestId])
            ->post('/_test-dispatch-correlated-job')
            ->assertOk();

        expect($response->headers->get('X-Request-Id'))->toBe($nginxRequestId)
            ->and(Queue::connection('redis')->size($queueName))->toBe(1);

        // Simulate a clean worker process with no HTTP request or Context in memory.
        Context::flush();
        app()->forgetInstance('request');

        Artisan::call('queue:work', [
            'connection' => 'redis',
            '--queue' => $queueName,
            '--once' => true,
            '--stop-when-empty' => true,
        ]);

        $appLines = parseJsonLines($paths['appLogPath']);
        $httpLog = collect($appLines)->firstWhere('message', 'http.request_completed');
        $jobLog = collect($appLines)->firstWhere('message', 'queue.correlated_job_executed');
        $audit = AuditLog::query()->where('event', 'data.job_correlated_action')->first();

        expect($httpLog)->toBeArray()
            ->and($httpLog['request_id'])->toBe($nginxRequestId)
            ->and($jobLog)->toBeArray()
            ->and($jobLog['request_id'])->toBe($nginxRequestId)
            ->and($jobLog['user_ulid'])->toBe($user->ulid)
            ->and($audit)->not->toBeNull()
            ->and($audit?->request_id)->toBe($nginxRequestId);
    } finally {
        Redis::connection()->del([
            'queues:'.$queueName,
            'queues:'.$queueName.':delayed',
            'queues:'.$queueName.':reserved',
            'queues:'.$queueName.':notify',
        ]);
    }
})->group('T-LG-07');

it('routes all defined operational events to the expected log channel and severity level', function (
    OperationalEvent $event,
    string $expectedChannel,
    string $expectedLevel,
): void {
    $paths = setupIsolatedJsonLogChannels();
    $this->corrTempDir = $paths['tempDir'];

    app(OperationalLogger::class)->record($event, ['probe' => true]);

    $targetPath = $expectedChannel === 'security' ? $paths['securityLogPath'] : $paths['appLogPath'];
    $otherPath = $expectedChannel === 'security' ? $paths['appLogPath'] : $paths['securityLogPath'];

    $records = parseJsonLines($targetPath);
    $otherRecords = parseJsonLines($otherPath);

    expect($records)->toHaveCount(1)
        ->and($otherRecords)->toBeEmpty()
        ->and($records[0]['channel'])->toBe($expectedChannel)
        ->and($records[0]['level'])->toBe($expectedLevel)
        ->and($records[0]['message'])->toBe($event->value);
})->with([
    'auth.login_failed' => [OperationalEvent::AuthLoginFailed, 'security', 'warning'],
    'auth.login_throttled' => [OperationalEvent::AuthLoginThrottled, 'security', 'warning'],
    'auth.two_factor_challenge_failed' => [OperationalEvent::AuthTwoFactorChallengeFailed, 'security', 'warning'],
    'security.access_denied' => [OperationalEvent::SecurityAccessDenied, 'security', 'warning'],
    'security.login_burst_detected' => [OperationalEvent::SecurityLoginBurstDetected, 'security', 'warning'],
    'security.webhook_signature_invalid' => [OperationalEvent::SecurityWebhookSignatureInvalid, 'security', 'warning'],
    'security.webhook_stale' => [OperationalEvent::SecurityWebhookStale, 'security', 'warning'],
    'security.ticket_wrong_cinema' => [OperationalEvent::SecurityTicketWrongCinema, 'security', 'warning'],
    'payment.late_success_anomaly' => [OperationalEvent::PaymentLateSuccessAnomaly, 'security', 'warning'],
    'payment.callback_delivery_failed' => [OperationalEvent::PaymentCallbackDeliveryFailed, 'app', 'error'],
    'booking.expire_failed' => [OperationalEvent::BookingExpireFailed, 'app', 'error'],
    'database.deadlock_retries_exceeded' => [OperationalEvent::DatabaseDeadlockRetriesExceeded, 'app', 'error'],
    'integrity.check_failed' => [OperationalEvent::IntegrityCheckFailed, 'security', 'critical'],
    'config.boot_rejected' => [OperationalEvent::ConfigGuardBootRejected, 'app', 'critical'],
    'rate_limiter.store_failed' => [OperationalEvent::RateLimiterStoreFailed, 'app', 'warning'],
])->group('T-LG-08');

it('writes real authentication, authorization, and config guard failures to their designated channels and levels', function (): void {
    $paths = setupIsolatedJsonLogChannels();
    $this->corrTempDir = $paths['tempDir'];

    $customer = User::factory()->withRole(UserRole::Customer)->create([
        'password' => Hash::make('ValidCustomerPass#2026'),
    ]);

    // 1. Failed login -> security warning
    $this->post(route('login.store'), [
        'email' => $customer->email,
        'password' => 'WrongPassword#2026',
    ])->assertSessionHasErrors('email');

    // 2. Access denied on admin route -> security warning
    $superAdminTarget = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $this->actingAs($customer)
        ->post(route('admin.staff.reset-2fa', ['user' => $superAdminTarget->ulid]))
        ->assertForbidden();

    // 3. Failed 2FA challenge -> security warning
    $google2fa = app(Google2FA::class);
    $secret = $google2fa->generateSecretKey();
    $admin = User::factory()->withRole(UserRole::CinemaAdmin)->create([
        'password' => Hash::make('AdminPass#2026!'),
        'two_factor_secret' => encrypt($secret),
        'two_factor_recovery_codes' => encrypt(json_encode(['RECOV-1111'])),
        'two_factor_confirmed_at' => now(),
    ]);

    $this->post('/logout');
    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'AdminPass#2026!',
    ])->assertRedirect(route('two-factor.login'));

    $ts = $google2fa->getTimestamp();
    $validCodes = [
        $google2fa->oathTotp($secret, $ts - 1),
        $google2fa->oathTotp($secret, $ts),
        $google2fa->oathTotp($secret, $ts + 1),
    ];
    $invalidCode = collect(['111222', '333444', '555666', '777888'])
        ->first(static fn (string $candidate): bool => ! in_array($candidate, $validCodes, true)) ?? '999000';

    $this->post(route('two-factor.login.store'), ['code' => $invalidCode])
        ->assertSessionHasErrors('code');

    // 4. ConfigGuard boot rejection -> app critical
    $guard = new ConfigGuard(new Repository([
        'app' => ['env' => 'production', 'debug' => true, 'timezone' => 'UTC', 'key' => ''],
        'session' => ['secure' => true, 'http_only' => true, 'cookie' => '__Host-rc', 'path' => '/', 'domain' => null],
        'hashing' => ['driver' => 'argon2id'],
        'database' => ['default' => 'mysql', 'connections' => ['mysql' => ['password' => 'secret']], 'redis' => ['default' => ['password' => 'secret']]],
        'richie_cinema' => [
            'seat_hold_minutes' => 10,
            'max_seats_per_booking' => 6,
            'booking_close_minutes_before' => 10,
            'max_pending_bookings_per_user' => 3,
            'seat_poll_interval_seconds' => 10,
            'payment_attempt_minutes' => 8,
            'payment_status_poll_seconds' => 2,
            'webhook_max_age_seconds' => 300,
            'webhook_max_body_bytes' => 8192,
            'ticket_validation_window_before_minutes' => 60,
            'ticket_manual_fail_limit_per_minute' => 10,
            'showtime_cleaning_gap_minutes' => 15,
            'showtime_max_days_ahead' => 90,
            'catalog_max_days_ahead' => 30,
            'price_min' => 1000,
            'price_max' => 1000000,
            'report_max_days' => 366,
            'report_export_max_rows' => 50000,
            'demo_rolling_showtimes' => false,
            'payment' => ['simulation' => true, 'webhook_secret' => str_repeat('ab', 32)],
            'ticket' => ['token_key' => str_repeat('cd', 32)],
            'demo' => ['mode' => false, 'seed_staff' => false, 'account_password' => null],
        ],
    ]), static fn (): bool => true);

    expect(static fn () => $guard->validate())->toThrow(RuntimeException::class);

    $securityLogs = parseJsonLines($paths['securityLogPath']);
    $appLogs = parseJsonLines($paths['appLogPath']);

    expect(collect($securityLogs)->firstWhere('message', 'auth.login_failed')['level'] ?? null)->toBe('warning')
        ->and(collect($securityLogs)->firstWhere('message', 'security.access_denied')['level'] ?? null)->toBe('warning')
        ->and(collect($securityLogs)->firstWhere('message', 'auth.two_factor_challenge_failed')['level'] ?? null)->toBe('warning')
        ->and(collect($appLogs)->firstWhere('message', 'Configuration guard rejected application boot.')['level'] ?? null)->toBe('critical');
})->group('T-LG-08');

it('persists login and admin actions to audit_logs table rather than only log files', function (): void {
    $paths = setupIsolatedJsonLogChannels();
    $this->corrTempDir = $paths['tempDir'];

    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create([
        'password' => Hash::make('SuperAdminPass#2026!'),
    ]);
    $staff = User::factory()->withRole(UserRole::CinemaAdmin)->withTwoFactor()->create();

    $google2fa = app(Google2FA::class);
    $secret = decrypt((string) $superAdmin->two_factor_secret);
    $code = $google2fa->getCurrentOtp($secret);

    $this->withServerVariables(['NGINX_REQUEST_ID' => 'nginxAuditLogin0123456789'])
        ->post(route('login.store'), [
            'email' => $superAdmin->email,
            'password' => 'SuperAdminPass#2026!',
        ])->assertRedirect(route('two-factor.login'));

    $this->withServerVariables(['NGINX_REQUEST_ID' => 'nginxAudit2FA0123456789ab'])
        ->post(route('two-factor.login.store'), ['code' => $code])
        ->assertRedirect();

    $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->withServerVariables(['NGINX_REQUEST_ID' => 'nginxAuditAdmin0123456789'])
        ->post(route('admin.staff.reset-2fa', ['user' => $staff->ulid]))
        ->assertRedirect();

    $loginAudit = AuditLog::query()
        ->where('event', 'auth.login_succeeded')
        ->where('actor_user_id', $superAdmin->id)
        ->first();

    $adminResetAudit = AuditLog::query()
        ->where('event', 'auth.two_factor_reset_by_admin')
        ->where('actor_user_id', $superAdmin->id)
        ->where('subject_id', $staff->id)
        ->first();

    expect($loginAudit)->not->toBeNull()
        ->and($loginAudit?->category)->toBe(AuditCategory::Auth)
        ->and($loginAudit?->actor_role)->toBe(UserRole::SuperAdmin)
        ->and($loginAudit?->request_id)->toBe('nginxAudit2FA0123456789ab')
        ->and($adminResetAudit)->not->toBeNull()
        ->and($adminResetAudit?->category)->toBe(AuditCategory::Auth)
        ->and($adminResetAudit?->request_id)->toBe('nginxAuditAdmin0123456789')
        ->and($adminResetAudit?->metadata['target_ulid'] ?? null)->toBe($staff->ulid);
})->group('T-LG-09');
