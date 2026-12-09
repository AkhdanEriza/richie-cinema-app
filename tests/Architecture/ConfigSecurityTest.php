<?php

declare(strict_types=1);

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * @return array<string, string>
 */
function parseEnvExample(string $path): array
{
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    expect($lines)->not->toBeFalse();

    $variables = [];

    foreach ($lines ?: [] as $line) {
        $trimmed = trim($line);

        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }

        $parts = explode('=', $trimmed, 2);

        if (count($parts) === 2) {
            $variables[trim($parts[0])] = trim($parts[1]);
        }
    }

    return $variables;
}

it('documents all required variables in .env.example with empty secret values', function () {
    $root = dirname(__DIR__, 2);
    $envExamplePath = $root.'/.env.example';

    expect(is_file($envExamplePath))->toBeTrue();

    $variables = parseEnvExample($envExamplePath);

    $requiredVariables = [
        'APP_NAME',
        'APP_ENV',
        'APP_KEY',
        'APP_PREVIOUS_KEYS',
        'APP_DEBUG',
        'APP_URL',
        'APP_TIMEZONE',
        'APP_LOCALE',
        'APP_FALLBACK_LOCALE',
        'LOG_CHANNEL',
        'LOG_LEVEL',
        'DB_CONNECTION',
        'DB_HOST',
        'DB_PORT',
        'DB_DATABASE',
        'DB_USERNAME',
        'DB_PASSWORD',
        'DB_MIGRATOR_USERNAME',
        'DB_MIGRATOR_PASSWORD',
        'DB_BACKUP_PASSWORD',
        'DB_ROOT_PASSWORD',
        'REDIS_HOST',
        'REDIS_PORT',
        'REDIS_PASSWORD',
        'CACHE_STORE',
        'QUEUE_CONNECTION',
        'SESSION_DRIVER',
        'SESSION_LIFETIME',
        'SESSION_SECURE_COOKIE',
        'SESSION_COOKIE',
        'SESSION_SAME_SITE',
        'SESSION_HTTP_ONLY',
        'HASH_DRIVER',
        'HASH_MEMORY_KIB',
        'HASH_TIME',
        'HASH_THREADS',
        'HASH_VERIFY',
        'MAIL_MAILER',
        'MAIL_HOST',
        'MAIL_PORT',
        'MAIL_USERNAME',
        'MAIL_PASSWORD',
        'MAIL_FROM_ADDRESS',
        'MAIL_FROM_NAME',
        'PAYMENT_SIMULATION',
        'WEBHOOK_URL',
        'PAYMENT_WEBHOOK_SECRET',
        'PAYMENT_WEBHOOK_SECRET_PREVIOUS',
        'TICKET_TOKEN_KEY',
        'DEMO_MODE',
        'DEMO_ROLLING_SHOWTIMES',
        'SEED_DEMO_STAFF',
        'DEMO_ACCOUNT_PASSWORD',
        'TRUSTED_PROXIES',
        'RICHIE_CINEMA_SEAT_HOLD_MINUTES',
        'RICHIE_CINEMA_MAX_SEATS',
        'RICHIE_CINEMA_BOOKING_CLOSE_MINUTES',
        'RICHIE_CINEMA_MAX_PENDING',
        'RICHIE_CINEMA_SEAT_POLL_SECONDS',
        'RICHIE_CINEMA_PAYMENT_ATTEMPT_MINUTES',
        'RICHIE_CINEMA_PAYMENT_POLL_SECONDS',
        'RICHIE_CINEMA_WEBHOOK_MAX_AGE',
        'RICHIE_CINEMA_WEBHOOK_MAX_BODY',
        'RICHIE_CINEMA_TICKET_WINDOW_MINUTES',
        'RICHIE_CINEMA_TICKET_MANUAL_FAIL_LIMIT',
        'RICHIE_CINEMA_CLEANING_GAP_MINUTES',
        'RICHIE_CINEMA_SHOWTIME_MAX_DAYS',
        'RICHIE_CINEMA_CATALOG_MAX_DAYS',
        'RICHIE_CINEMA_PRICE_MIN',
        'RICHIE_CINEMA_PRICE_MAX',
        'RICHIE_CINEMA_REPORT_MAX_DAYS',
        'RICHIE_CINEMA_EXPORT_MAX_ROWS',
        'GOOGLE_CLIENT_ID',
        'GOOGLE_CLIENT_SECRET',
        'GOOGLE_REDIRECT_URI',
    ];

    foreach ($requiredVariables as $name) {
        expect($variables)->toHaveKey($name);
    }

    $secretVariables = [
        'APP_KEY',
        'APP_PREVIOUS_KEYS',
        'DB_PASSWORD',
        'DB_MIGRATOR_PASSWORD',
        'DB_BACKUP_PASSWORD',
        'DB_ROOT_PASSWORD',
        'REDIS_PASSWORD',
        'MAIL_PASSWORD',
        'PAYMENT_WEBHOOK_SECRET',
        'PAYMENT_WEBHOOK_SECRET_PREVIOUS',
        'TICKET_TOKEN_KEY',
        'DEMO_ACCOUNT_PASSWORD',
        'GOOGLE_CLIENT_SECRET',
    ];

    foreach ($secretVariables as $secretName) {
        expect($variables[$secretName])->toBe('');
    }
})->group('T-CF-05');

it('ignores .env files and variants in .gitignore while keeping .env.example tracked', function () {
    $root = dirname(__DIR__, 2);
    $gitignore = file_get_contents($root.'/.gitignore');

    expect($gitignore)
        ->not->toBeFalse()
        ->toContain(".env\n")
        ->toContain(".env.*\n")
        ->toContain('!.env.example');

    if (is_dir($root.'/.git') && (new ExecutableFinder)->find('git') !== null) {
        foreach (['.env', '.env.local', '.env.production', '.env.testing'] as $ignoredFile) {
            $process = new Process(['git', 'check-ignore', '--quiet', $ignoredFile], $root);
            $process->run();

            expect($process->getExitCode())->toBe(0);
        }

        $exampleProcess = new Process(['git', 'check-ignore', '--quiet', '.env.example'], $root);
        $exampleProcess->run();

        expect($exampleProcess->getExitCode())->toBe(1);
    }
})->group('T-CF-06');

it('enforces ci secret scanning and keeps tracked config files free of hardcoded secrets', function () {
    $root = dirname(__DIR__, 2);
    $ciWorkflow = file_get_contents($root.'/.github/workflows/ci.yml');

    expect($ciWorkflow)
        ->not->toBeFalse()
        ->toContain('secret-detection:')
        ->toContain('fetch-depth: 0')
        ->toContain('--exit-code 2')
        ->toContain('--redact')
        ->toContain('needs: [pint, frontend-lint, larastan, audit-deps, secret-detection, pest, vitest]');

    $targets = [
        $root.'/.env.example',
        $root.'/docker-compose.yml',
    ];

    $configFiles = glob($root.'/config/*.php');
    if (is_array($configFiles)) {
        $targets = array_merge($targets, $configFiles);
    }

    $secretPatterns = [
        '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
        '/APP_KEY[ \t]*=[ \t]*base64:[A-Za-z0-9+\/=]{16,}/',
        '/^(?:PAYMENT_WEBHOOK_SECRET|TICKET_TOKEN_KEY|DB_PASSWORD|REDIS_PASSWORD|MAIL_PASSWORD)[ \t]*=[ \t]*[^\s#]+/m',
    ];

    foreach ($targets as $filePath) {
        $contents = file_get_contents($filePath);
        expect($contents)->not->toBeFalse();

        foreach ($secretPatterns as $pattern) {
            expect(preg_match($pattern, (string) $contents))->toBe(0);
        }
    }
})->group('T-CF-08');
