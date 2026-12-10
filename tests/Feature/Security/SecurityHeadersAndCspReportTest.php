<?php

declare(strict_types=1);

use App\Actions\System\RecordCspReport;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    Cache::flush();
});

afterEach(function (): void {
    if (isset($this->tempCspLogDir) && is_string($this->tempCspLogDir) && is_dir($this->tempCspLogDir)) {
        foreach (['security', 'security_stderr', 'security_file'] as $channel) {
            Log::forgetChannel($channel);
        }

        $files = glob($this->tempCspLogDir.'/*');
        if (is_array($files)) {
            foreach ($files as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }

        @rmdir($this->tempCspLogDir);
    }

    $this->tempCspLogDir = null;
});

function configureTemporarySecurityLog(): string
{
    $tempDir = sys_get_temp_dir().'/richie-csp-log-'.bin2hex(random_bytes(8));
    mkdir($tempDir, 0775, true);

    $securityLogPath = $tempDir.'/security.log';

    config([
        'logging.channels.security.channels' => ['security_stderr'],
        'logging.channels.security_stderr.handler_with.stream' => $securityLogPath,
    ]);

    foreach (['security', 'security_stderr', 'security_file'] as $channel) {
        Log::forgetChannel($channel);
    }

    return $securityLogPath;
}

it('configures Nginx security headers, CSP report-only snippets, and strict asset policies', function (): void {
    $defaultConf = (string) file_get_contents(base_path('docker/nginx/default.conf'));
    $devSnippet = (string) file_get_contents(base_path('docker/nginx/snippets/security-headers.conf'));
    $prodSnippet = (string) file_get_contents(base_path('docker/nginx/snippets/security-headers-prod.conf'));
    $compose = (string) file_get_contents(base_path('docker-compose.yml'));
    $headerScript = (string) file_get_contents(base_path('scripts/check-security-headers.sh'));
    $appBlade = (string) file_get_contents(base_path('resources/views/app.blade.php'));
    $welcomeVue = (string) file_get_contents(base_path('resources/js/pages/Welcome.vue'));

    expect($defaultConf)
        ->toContain('map $request_path_no_query $permissions_policy')
        ->toContain('~*^/validator(?:/|$) "camera=(self), microphone=(), geolocation=(), payment=()";')
        ->toContain('default              "camera=(), microphone=(), geolocation=(), payment=()";')
        ->toContain('include /etc/nginx/snippets/security-headers.conf;');

    // location /build/ overrides inherited headers via add_header Cache-Control, so snippet must be re-included
    preg_match('/location \/build\/ \{[^}]*\}/s', $defaultConf, $buildBlockMatches);
    expect($buildBlockMatches[0] ?? '')
        ->toContain('add_header Cache-Control "public, immutable" always;')
        ->toContain('include /etc/nginx/snippets/security-headers.conf;');

    foreach ([$devSnippet, $prodSnippet] as $snippet) {
        expect($snippet)
            ->toContain('add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;')
            ->toContain('add_header X-Content-Type-Options "nosniff" always;')
            ->toContain('add_header Referrer-Policy "strict-origin-when-cross-origin" always;')
            ->toContain('add_header X-Frame-Options "DENY" always;')
            ->toContain('add_header Permissions-Policy $permissions_policy always;')
            ->toContain('add_header Cross-Origin-Opener-Policy "same-origin" always;')
            ->toContain('add_header Cross-Origin-Resource-Policy "same-origin" always;')
            ->toContain('Content-Security-Policy-Report-Only')
            ->toContain('report-uri /csp-report');
    }

    expect($prodSnippet)
        ->toContain("default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; report-uri /csp-report")
        ->not->toContain('unsafe-inline')
        ->not->toContain('5173');

    expect($compose)->toContain('./docker/nginx/snippets:/etc/nginx/snippets:ro');
    expect($headerScript)->toContain('content-security-policy-report-only');
    expect($appBlade)->not->toContain('<style>');
    expect($welcomeVue)->not->toContain('https://rsms.me');
})->group('T-SC-01', 'T-DK-08');

it('sets private no-store cache headers on sensitive auth, settings, and admin routes', function (): void {
    $customer = User::factory()->withRole(UserRole::Customer)->create();
    $admin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();

    foreach (['/login', '/register'] as $guestSensitivePath) {
        $cacheControl = (string) $this->get($guestSensitivePath)->assertOk()->headers->get('Cache-Control');
        expect($cacheControl)->toContain('private')->toContain('no-store');
    }

    foreach ([route('dashboard'), route('settings.profile.edit'), route('settings.two-factor.show')] as $authSensitivePath) {
        $cacheControl = (string) $this->actingAs($customer)->get($authSensitivePath)->assertOk()->headers->get('Cache-Control');
        expect($cacheControl)->toContain('private')->toContain('no-store');
    }

    $passwordEditCacheControl = (string) $this->actingAs($customer)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->get(route('settings.password.edit'))
        ->assertOk()
        ->headers
        ->get('Cache-Control');
    expect($passwordEditCacheControl)->toContain('private')->toContain('no-store');

    $adminResponse = $this->actingAs($admin)
        ->withSession([
            'auth.password_confirmed_at' => now()->getTimestamp(),
            'auth.two_factor_passed_at' => now()->getTimestamp(),
        ])
        ->post(route('admin.staff.reset-2fa', ['user' => $customer->ulid]));
    $adminCacheControl = (string) $adminResponse->headers->get('Cache-Control');
    expect($adminCacheControl)->toContain('private')->toContain('no-store');
})->group('T-SC-02');

it('blocks access to dotfiles, config files, vendor, and storage paths', function (): void {
    $defaultConf = (string) file_get_contents(base_path('docker/nginx/default.conf'));

    expect($defaultConf)
        ->toContain('location ~ /\.(?!well-known)')
        ->toContain('deny all;')
        ->toContain('location ~ \.php$')
        ->toContain('return 404;');

    foreach (['/.env', '/.git/HEAD', '/vendor/autoload.php', '/storage/logs/laravel.log', '/composer.json'] as $sensitivePath) {
        $status = $this->get($sensitivePath)->getStatusCode();
        expect(in_array($status, [403, 404], true))->toBeTrue();
    }
})->group('T-SC-08');

it('accepts valid csp reports to security log only, rejects oversized or invalid payloads, and rate limits reports', function (): void {
    $securityLogPath = configureTemporarySecurityLog();
    $this->tempCspLogDir = dirname($securityLogPath);

    $auditCountBefore = AuditLog::query()->count();

    $validPayload = json_encode([
        'csp-report' => [
            'document-uri' => 'https://richie-cinema.test/login?token=secret-query-value#frag',
            'blocked-uri' => 'https://evil.example/script.js?secret=123',
            'violated-directive' => 'script-src',
            'effective-directive' => 'script-src-elem',
            'disposition' => 'report',
            'status-code' => 200,
            'source-file' => 'https://richie-cinema.test/app.js?v=1',
            'line-number' => 14,
            'column-number' => 22,
            'script-sample' => 'alert("secret-sample-not-logged")',
            'original-policy' => 'default-src self',
        ],
    ], JSON_THROW_ON_ERROR);

    $this->withServerVariables(['REMOTE_ADDR' => '10.90.0.1'])
        ->call('POST', route('csp.report'), [], [], [], [
            'CONTENT_TYPE' => 'application/csp-report',
        ], $validPayload)
        ->assertNoContent();

    expect(AuditLog::query()->count())->toBe($auditCountBefore);

    $rawSecurityLog = (string) file_get_contents($securityLogPath);
    $lines = file($securityLogPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    expect($lines)->toBeArray()->toHaveCount(1);

    /** @var array<string, mixed> $decoded */
    $decoded = json_decode((string) $lines[0], true, 512, JSON_THROW_ON_ERROR);
    expect($decoded['channel'])->toBe('security')
        ->and($decoded['level'])->toBe('warning')
        ->and($decoded['message'])->toBe('security.csp_violation')
        ->and($decoded['context']['document_uri'])->toBe('https://richie-cinema.test/login')
        ->and($decoded['context']['blocked_uri'])->toBe('https://evil.example/script.js')
        ->and($decoded['context']['source_file'])->toBe('https://richie-cinema.test/app.js')
        ->and($decoded['context']['violated_directive'])->toBe('script-src')
        ->and($decoded['context']['effective_directive'])->toBe('script-src-elem')
        ->and($decoded['context']['disposition'])->toBe('report')
        ->and($decoded['context']['status_code'])->toBe(200)
        ->and($decoded['context']['line_number'])->toBe(14)
        ->and($decoded['context']['column_number'])->toBe(22);

    expect($rawSecurityLog)
        ->not->toContain('secret-query-value')
        ->not->toContain('secret=123')
        ->not->toContain('secret-sample-not-logged')
        ->not->toContain('original-policy');

    // Reject payload larger than 8192 bytes with 413 and no log entry
    $oversized = json_encode([
        'csp-report' => [
            'document-uri' => 'https://richie-cinema.test/'.str_repeat('a', RecordCspReport::MAX_BODY_BYTES + 100),
        ],
    ], JSON_THROW_ON_ERROR);

    $this->withServerVariables(['REMOTE_ADDR' => '10.90.0.1'])
        ->call('POST', route('csp.report'), [], [], [], [
            'CONTENT_TYPE' => 'application/csp-report',
        ], $oversized)
        ->assertStatus(413);

    // Reject malformed JSON and empty body with 400 and no log entry
    $this->withServerVariables(['REMOTE_ADDR' => '10.90.0.1'])
        ->call('POST', route('csp.report'), [], [], [], [
            'CONTENT_TYPE' => 'application/csp-report',
        ], '{invalid-json')
        ->assertStatus(400);

    $this->withServerVariables(['REMOTE_ADDR' => '10.90.0.1'])
        ->call('POST', route('csp.report'), [], [], [], [
            'CONTENT_TYPE' => 'application/csp-report',
        ], '   ')
        ->assertStatus(400);

    $linesAfterRejections = file($securityLogPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    expect($linesAfterRejections)->toBeArray()->toHaveCount(1);

    // Rate limit 60/min per IP
    for ($i = 0; $i < 59; $i++) {
        RateLimiter::hit('csp-report:csp-report|10.90.0.2', 60);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.90.0.2'])
        ->call('POST', route('csp.report'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], '{"body":{"blockedURL":"https://evil.example/ad.js","effectiveDirective":"script-src"}}')
        ->assertNoContent();

    $throttled = $this->withServerVariables(['REMOTE_ADDR' => '10.90.0.2'])
        ->call('POST', route('csp.report'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], '{"body":{"blockedURL":"https://evil.example/ad.js","effectiveDirective":"script-src"}}');
    $throttled->assertTooManyRequests();
    expect((int) $throttled->headers->get('Retry-After'))->toBeGreaterThan(0);
})->group('T-SC-14');
