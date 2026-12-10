<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Logging\LogRedactor;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * @return array{appLogPath: string, securityLogPath: string, tempDir: string}
 */
function configureTemporaryStructuredLogs(): array
{
    $tempDir = sys_get_temp_dir().'/richie-log-test-'.bin2hex(random_bytes(8));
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

function cleanupTemporaryLogs(?string $tempDir): void
{
    foreach (['stack', 'app', 'security', 'security_stderr', 'security_file', 'single', 'daily'] as $channel) {
        Log::forgetChannel($channel);
    }

    Context::flush();
    app()->forgetInstance('request');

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
function readJsonLogLines(string $path): array
{
    if (! is_file($path)) {
        return [];
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (! is_array($lines)) {
        return [];
    }

    $decoded = [];

    foreach ($lines as $line) {
        $entry = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        expect($entry)->toBeArray();
        $decoded[] = $entry;
    }

    return $decoded;
}

afterEach(function (): void {
    cleanupTemporaryLogs($this->tempLogDir ?? null);
    $this->tempLogDir = null;
});

it('configures stderr json channels and emits valid single-line json with required fields', function (): void {
    expect(config('logging.channels.app.handler_with.stream'))->toBe('php://stderr')
        ->and(config('logging.channels.security.driver'))->toBe('stack')
        ->and(config('logging.channels.security_stderr.handler_with.stream'))->toBe('php://stderr')
        ->and(config('logging.channels.security_file.path'))->toBe(storage_path('logs/security.log'))
        ->and(config('logging.channels.security_file.max_files'))->toBe(30);

    $paths = configureTemporaryStructuredLogs();
    $this->tempLogDir = $paths['tempDir'];

    $user = User::factory()->withRole(UserRole::Customer)->create([
        'name' => 'Visible Name Should Not Log',
        'email' => 'hidden-email@example.com',
    ]);

    Log::info('catalog.browsed', ['film_slug' => 'senja-cikarang']);
    Log::channel('security')->warning('security.webhook_stale', ['age_seconds' => 450]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk();

    $appLines = readJsonLogLines($paths['appLogPath']);
    $securityLines = readJsonLogLines($paths['securityLogPath']);

    expect($appLines)->not->toBeEmpty()
        ->and($securityLines)->toHaveCount(1);

    $directApp = $appLines[0];
    expect($directApp)->toHaveKeys(['timestamp', 'level', 'channel', 'message', 'request_id', 'context'])
        ->and($directApp['timestamp'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d+Z$/')
        ->and($directApp['level'])->toBe('info')
        ->and($directApp['channel'])->toBe('app')
        ->and($directApp['message'])->toBe('catalog.browsed')
        ->and($directApp['context']['film_slug'])->toBe('senja-cikarang');

    $securityLine = $securityLines[0];
    expect($securityLine)->toHaveKeys(['timestamp', 'level', 'channel', 'message', 'request_id', 'context'])
        ->and($securityLine['level'])->toBe('warning')
        ->and($securityLine['channel'])->toBe('security')
        ->and($securityLine['message'])->toBe('security.webhook_stale');

    $httpLine = collect($appLines)->firstWhere('message', 'http.request_completed');
    expect($httpLine)->toBeArray()
        ->and($httpLine['channel'])->toBe('app')
        ->and($httpLine['level'])->toBe('info')
        ->and($httpLine['request_id'])->toBeString()->not->toBeEmpty()
        ->and($httpLine['user_ulid'])->toBe($user->ulid)
        ->and($httpLine['role'])->toBe(UserRole::Customer->value)
        ->and($httpLine['route'])->toBe('dashboard')
        ->and($httpLine['method'])->toBe('GET')
        ->and($httpLine['status'])->toBe(200)
        ->and($httpLine['duration_ms'])->toBeNumeric()
        ->and($httpLine['ip'])->toBeString()->not->toBeEmpty();

    $serializedApp = (string) file_get_contents($paths['appLogPath']);
    expect($serializedApp)->not->toContain('hidden-email@example.com')
        ->not->toContain('Visible Name Should Not Log');
})->group('T-LG-01');

it('attaches X-Request-Id header matching the log request_id across success and error responses', function (): void {
    $paths = configureTemporaryStructuredLogs();
    $this->tempLogDir = $paths['tempDir'];

    $homeResponse = $this->get(route('home'))->assertOk();
    $homeRequestId = $homeResponse->headers->get('X-Request-Id');

    expect($homeRequestId)->toBeString()->not->toBeEmpty();

    $notFoundResponse = $this->get('/route-yang-tidak-ada-test')->assertNotFound();
    $notFoundRequestId = $notFoundResponse->headers->get('X-Request-Id');

    expect($notFoundRequestId)->toBeString()->not->toBeEmpty()
        ->and($notFoundRequestId)->not->toBe($homeRequestId);

    $appLines = readJsonLogLines($paths['appLogPath']);
    $matchedHome = collect($appLines)->first(
        static fn (array $line): bool => ($line['request_id'] ?? null) === $homeRequestId && ($line['message'] ?? null) === 'http.request_completed',
    );
    $matchedNotFound = collect($appLines)->first(
        static fn (array $line): bool => ($line['request_id'] ?? null) === $notFoundRequestId && ($line['message'] ?? null) === 'http.request_completed',
    );

    expect($matchedHome)->toBeArray()
        ->and($matchedHome['status'])->toBe(200)
        ->and($matchedNotFound)->toBeArray()
        ->and($matchedNotFound['status'])->toBe(404);
})->group('T-LG-02');

it('ignores spoofed client X-Request-Id headers and prefers validated nginx request_id', function (): void {
    $paths = configureTemporaryStructuredLogs();
    $this->tempLogDir = $paths['tempDir'];

    $spoofed = 'spoofed-client-request-id-999';

    $guestResponse = $this->withHeaders(['X-Request-Id' => $spoofed])
        ->get(route('home'))
        ->assertOk();

    $generatedId = $guestResponse->headers->get('X-Request-Id');
    expect($generatedId)->toBeString()
        ->and($generatedId)->not->toBe($spoofed)
        ->and($generatedId)->toMatch('/^[a-f0-9]{32}$/');

    $nginxRequestId = 'nginxCorrId0123456789abcdef';
    $proxiedResponse = $this->withServerVariables(['NGINX_REQUEST_ID' => $nginxRequestId])
        ->withHeaders(['X-Request-Id' => $spoofed])
        ->get(route('home'))
        ->assertOk();

    expect($proxiedResponse->headers->get('X-Request-Id'))->toBe($nginxRequestId);

    $invalidNginxResponse = $this->withServerVariables(['NGINX_REQUEST_ID' => "bad\nheader\rvalue"])
        ->withHeaders(['X-Request-Id' => $spoofed])
        ->get(route('home'))
        ->assertOk();

    $fallbackId = $invalidNginxResponse->headers->get('X-Request-Id');
    expect($fallbackId)->toBeString()
        ->and($fallbackId)->not->toBe($spoofed)
        ->and($fallbackId)->toMatch('/^[a-f0-9]{32}$/');

    $rawLogContents = (string) file_get_contents($paths['appLogPath']);
    expect($rawLogContents)->not->toContain($spoofed)
        ->toContain($generatedId)
        ->toContain($nginxRequestId);

    Context::flush();
    app()->forgetInstance('request');
    $untrustedRequest = Request::create('/synthetic', 'GET', server: ['HTTP_X_REQUEST_ID' => $spoofed]);
    $audit = app(AuditLogger::class)->log(
        category: AuditCategory::Data,
        event: 'data.test_untrusted_header',
        request: $untrustedRequest,
    );

    expect($audit->request_id)->toBeNull();
})->group('T-LG-03');

it('redacts passwords, tokens, authorization headers, cookies, 2fa codes, emails, and long secrets from logs', function (): void {
    $paths = configureTemporaryStructuredLogs();
    $this->tempLogDir = $paths['tempDir'];

    $canaryPassword = 'CanaryPassword!2026#Secret';
    $canaryToken = 'CanaryResetToken_AbCdEf1234567890';
    $canaryBearer = 'Bearer CanaryJwtOrOpaqueToken1234567890';
    $canaryCookie = 'richie_session=CanarySessionSecretValue123456';
    $canaryTotpSecret = 'JBSWY3DPEHPK3PXP';
    $canaryTotpCode = '849201';
    $canaryRecovery = 'CANARY-RECOV-9988';
    $canarySignature = 'sig_canary_hmac_1234567890abcdef';
    $canaryIdempotency = 'idem-canary-key-999';
    $canaryEmail = 'canary.person@example.com';
    $canaryName = 'Canary Full Name';
    $canaryBase64Key = 'base64:'.base64_encode('0123456789abcdef0123456789abcdef');
    $canaryArgon = '$argon2id$v=19$m=65536,t=3,p=1$c2FsdHNhbHQ$aGFzaGhhc2g';
    $encodeJwtSegment = static fn (string $json): string => rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    $canaryJwt = implode('.', [
        $encodeJwtSegment('{"alg":"HS256","typ":"JWT"}'),
        $encodeJwtSegment('{"sub":"canary-12345"}'),
        $encodeJwtSegment('canary-signature-segment-123456'),
    ]);
    $canaryLongHex = str_repeat('a1b2c3d4', 6);
    $canaryEmailHmac = hash_hmac('sha256', $canaryEmail, 'test-hmac-key');

    Log::error('auth.redaction_probe {token}', [
        'password' => $canaryPassword,
        'password_confirmation' => $canaryPassword,
        'current_password' => $canaryPassword,
        'token' => $canaryToken,
        'Authorization' => $canaryBearer,
        'cookie' => $canaryCookie,
        'set-cookie' => $canaryCookie,
        'secret' => $canaryTotpSecret,
        'two_factor_secret' => $canaryTotpSecret,
        'two_factor_recovery_codes' => [$canaryRecovery],
        'recovery_code' => $canaryRecovery,
        'code' => $canaryTotpCode,
        'idempotency_key' => $canaryIdempotency,
        'X-RichieCinema-Signature' => $canarySignature,
        'email' => $canaryEmail,
        'name' => $canaryName,
        'nested' => [
            'user_email' => $canaryEmail,
            'inline_bearer' => 'Auth header: '.$canaryBearer,
            'inline_argon' => $canaryArgon,
            'inline_jwt' => $canaryJwt,
            'inline_base64' => $canaryBase64Key,
            'inline_hex' => $canaryLongHex,
            'inline_json_secret' => '{"token":"short-json-secret","password":"short-json-password"}',
            'inline_kv_secret' => 'token=short-kv-secret&safe=ok',
        ],
        'exception' => new RuntimeException('Failure for '.$canaryEmail.' with '.$canaryBearer.' and '.$canaryBase64Key, 422),
        'email_hmac' => $canaryEmailHmac,
        'status_code' => 422,
    ]);

    Route::post('/_test-redaction-probe', static function (Request $request): string {
        Log::info('http.redaction_probe', [
            'password' => $request->input('password'),
            'token' => $request->input('token'),
            'authorization' => $request->header('Authorization'),
            'cookie' => $request->header('Cookie'),
            'code' => $request->input('code'),
        ]);

        return 'ok';
    });

    $this->withHeaders([
        'Authorization' => $canaryBearer,
        'Cookie' => $canaryCookie,
        'X-RichieCinema-Signature' => $canarySignature,
    ])->post('/_test-redaction-probe', [
        'password' => $canaryPassword,
        'token' => $canaryToken,
        'code' => $canaryTotpCode,
    ])->assertOk();

    $rawLog = (string) file_get_contents($paths['appLogPath']);

    $canaries = [
        $canaryPassword,
        $canaryToken,
        $canaryBearer,
        $canaryCookie,
        $canaryTotpSecret,
        $canaryTotpCode,
        $canaryRecovery,
        $canarySignature,
        $canaryIdempotency,
        $canaryEmail,
        $canaryName,
        $canaryBase64Key,
        $canaryArgon,
        $canaryJwt,
        $canaryLongHex,
        'short-json-secret',
        'short-json-password',
        'short-kv-secret',
    ];

    foreach ($canaries as $canary) {
        expect($rawLog)->not->toContain($canary);
    }

    $lines = readJsonLogLines($paths['appLogPath']);
    $probeLine = collect($lines)->firstWhere('message', 'auth.redaction_probe '.LogRedactor::REDACTED);

    expect($probeLine)->toBeArray()
        ->and($probeLine['context']['password'])->toBe(LogRedactor::REDACTED)
        ->and($probeLine['context']['email_hmac'])->toBe($canaryEmailHmac)
        ->and($probeLine['context']['status_code'])->toBe(422)
        ->and($probeLine['context']['exception']['code'])->toBe(422)
        ->and($probeLine['context']['exception']['file'])->toContain('StructuredLoggingAndRedactionTest.php')
        ->not->toContain(LogRedactor::REDACTED);

    $redactor = app(LogRedactor::class);
    $stackPath = '/app/vendor/laravel/framework/src/Illuminate/Encryption/EncryptionServiceProvider.php:83';
    expect($redactor->redactString($stackPath))->toBe($stackPath)
        ->and($redactor->redactString('AbCdEf1234567890GhIjKlMnOpQrStUvWx=='))->toBe(LogRedactor::REDACTED)
        ->and($redactor->redactNormalizedException(['message' => 'AbCdEfGhIjKlMnOpQrStUvWxYzAbCdEf']))
        ->toBe(['message' => LogRedactor::REDACTED])
        ->and($redactor->redactArray(['detail' => 'AbCdEf12/GhIjKl3MnOpQr4StUvWxYz5']))
        ->toBe(['detail' => LogRedactor::REDACTED]);
})->group('T-LG-04', 'T-CF-10');

it('redacts QR tokens and ticket validation values from application logs, audit logs, and nginx access logs', function (): void {
    $paths = configureTemporaryStructuredLogs();
    $this->tempLogDir = $paths['tempDir'];

    $qrToken = 'RC1.ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $shortCode = 'AB23CD45EF';

    Log::info('ticket.validation_attempted '.$qrToken, [
        'value' => $shortCode,
        'qr_token' => $qrToken,
        'nested' => [
            'payload' => 'Scanned '.$qrToken,
        ],
        'exception' => new RuntimeException('Invalid ticket '.$qrToken),
    ]);

    $audit = app(AuditLogger::class)->log(
        category: AuditCategory::Security,
        event: 'ticket.validation_probe',
        metadata: [
            'value' => $qrToken,
            'code' => $shortCode,
            'note' => 'Manual code '.$qrToken,
        ],
    );

    $rawAppLog = (string) file_get_contents($paths['appLogPath']);
    $serializedAudit = json_encode($audit->toArray(), JSON_THROW_ON_ERROR);

    expect($rawAppLog)
        ->not->toContain($qrToken)
        ->not->toContain($shortCode)
        ->toContain(LogRedactor::REDACTED);

    expect($serializedAudit)
        ->not->toContain($qrToken)
        ->not->toContain($shortCode);

    $nginxConfig = (string) file_get_contents(base_path('docker/nginx/default.conf'));
    expect($nginxConfig)
        ->toContain('RC1\.[A-Z2-7]{32}')
        ->toContain('"uri":"$masked_uri"')
        ->not->toContain('"uri":"$request_uri"')
        ->not->toContain('$query_string"');
})->group('T-LG-05');

it('masks sensitive reset, verification, and invitation paths in nginx access log config', function (): void {
    $nginxConfig = (string) file_get_contents(base_path('docker/nginx/default.conf'));

    expect($nginxConfig)
        ->toContain('map $request_uri $request_path_no_query')
        ->toContain('map $request_path_no_query $masked_uri')
        ->toContain('~*^/reset-password/[^/]+            /reset-password/[masked];')
        ->toContain('~*^/email/verify/[^/]+/[^/]+        /email/verify/[masked]/[masked];')
        ->toContain('~*^/invitations/[^/]+/accept        /invitations/[masked]/accept;')
        ->toContain('~%                                  /[masked];')
        ->toContain('"duration_seconds":$request_time')
        ->toContain('log_format json_access escape=json')
        ->toContain('access_log /dev/stdout json_access;')
        ->toContain('fastcgi_param HTTP_X_REQUEST_ID $request_id;')
        ->toContain('fastcgi_param NGINX_REQUEST_ID $request_id;');

    $simulateNginxMask = static function (string $requestUri): string {
        $path = explode('?', $requestUri, 2)[0];

        return match (true) {
            preg_match('#^/reset-password/[^/]+#i', $path) === 1 => '/reset-password/[masked]',
            preg_match('#^/email/verify/[^/]+/[^/]+#i', $path) === 1 => '/email/verify/[masked]/[masked]',
            preg_match('#^/invitations/[^/]+/accept#i', $path) === 1 => '/invitations/[masked]/accept',
            preg_match('#RC1\.[A-Z2-7]{32}#', $path) === 1 => '/[masked]',
            str_contains($path, '%') => '/[masked]',
            default => $path,
        };
    };

    expect($simulateNginxMask('/reset-password/secret-reset-token-123?email=a@b.com'))
        ->toBe('/reset-password/[masked]')
        ->and($simulateNginxMask('/%72eset-password/secret-reset-token-123?email=a@b.com'))
        ->toBe('/[masked]')
        ->and($simulateNginxMask('/email/verify/01ARZ3NDEKTSV4RRFFQ69G5FAV/hash-secret-999?expires=123&signature=sig'))
        ->toBe('/email/verify/[masked]/[masked]')
        ->and($simulateNginxMask('/invitations/01ARZ3NDEKTSV4RRFFQ69G5FAV/accept?expires=123&signature=sig'))
        ->toBe('/invitations/[masked]/accept')
        ->and($simulateNginxMask('/validator?value=RC1.ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'))
        ->toBe('/validator');
})->group('T-LG-06');

it('keeps logging when request user resolution throws during a failure', function (): void {
    $paths = configureTemporaryStructuredLogs();
    $this->tempLogDir = $paths['tempDir'];

    $request = Request::create('/failing-user-lookup', 'GET');
    $request->attributes->set('request_id', 'reqUserFail0123456789abcdef');
    $request->setUserResolver(static function (): never {
        throw new RuntimeException('Simulated database outage');
    });

    app()->instance('request', $request);
    Context::add('request_id', 'reqUserFail0123456789abcdef');

    Log::error('database.outage_logged', ['stage' => 'test']);

    $lines = readJsonLogLines($paths['appLogPath']);
    expect($lines)->toHaveCount(1)
        ->and($lines[0]['request_id'])->toBe('reqUserFail0123456789abcdef')
        ->and($lines[0]['message'])->toBe('database.outage_logged');
})->group('T-LG-01');
