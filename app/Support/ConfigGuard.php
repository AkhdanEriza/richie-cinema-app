<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final class ConfigGuard
{
    /**
     * @var array<string, array{int, int}>
     */
    private const INTEGER_BOUNDS = [
        'richie_cinema.seat_hold_minutes' => [3, 30],
        'richie_cinema.max_seats_per_booking' => [1, 10],
        'richie_cinema.booking_close_minutes_before' => [0, 60],
        'richie_cinema.max_pending_bookings_per_user' => [1, 10],
        'richie_cinema.seat_poll_interval_seconds' => [5, 60],
        'richie_cinema.payment_attempt_minutes' => [2, 30],
        'richie_cinema.payment_status_poll_seconds' => [1, 10],
        'richie_cinema.webhook_max_age_seconds' => [60, 900],
        'richie_cinema.webhook_max_body_bytes' => [1024, 65536],
        'richie_cinema.ticket_validation_window_before_minutes' => [0, 180],
        'richie_cinema.ticket_manual_fail_limit_per_minute' => [3, 30],
        'richie_cinema.showtime_cleaning_gap_minutes' => [0, 60],
        'richie_cinema.showtime_max_days_ahead' => [7, 365],
        'richie_cinema.catalog_max_days_ahead' => [7, 90],
        'richie_cinema.report_max_days' => [31, 731],
        'richie_cinema.report_export_max_rows' => [1000, 200000],
    ];

    /**
     * @var list<string>
     */
    private const BOOLEAN_KEYS = [
        'richie_cinema.demo_rolling_showtimes',
        'richie_cinema.demo.mode',
        'richie_cinema.demo.seed_staff',
    ];

    /**
     * @var list<string>
     */
    private const PLACEHOLDER_MARKERS = [
        'changeme',
        'change-me',
        'example',
        'placeholder',
        'replace-me',
        'your-',
        'dummy',
        'test-secret',
        'sample',
        'secret-key',
    ];

    /**
     * @param  (Closure(): bool)|null  $argon2idAvailable
     */
    public function __construct(
        private readonly Repository $config,
        private readonly ?Closure $argon2idAvailable = null,
    ) {}

    public static function normalizeInt(mixed $value): mixed
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            if (preg_match('/^-?\d+$/', $trimmed) === 1) {
                return (int) $trimmed;
            }
        }

        return $value;
    }

    public function validate(bool $enforceProductionInvariants = true, bool $allowDemoAccountPassword = false): void
    {
        $violations = [];

        $this->validateRichieCinemaConfig($violations);

        if ($enforceProductionInvariants && $this->config->get('app.env') === 'production') {
            $this->validateProductionInvariants($violations, $allowDemoAccountPassword);
        }

        if ($violations !== []) {
            Log::critical('Configuration guard rejected application boot.', [
                'violations' => $violations,
            ]);

            throw new RuntimeException('Invalid application configuration: '.implode('; ', $violations));
        }
    }

    /**
     * @param  list<string>  $violations
     */
    private function validateRichieCinemaConfig(array &$violations): void
    {
        foreach (self::INTEGER_BOUNDS as $key => [$min, $max]) {
            $value = $this->config->get($key);

            if (! is_int($value)) {
                $violations[] = sprintf('%s must be an integer', $key);

                continue;
            }

            if ($value < $min || $value > $max) {
                $violations[] = sprintf('%s must be between %d and %d', $key, $min, $max);
            }
        }

        $priceMin = $this->config->get('richie_cinema.price_min');
        $priceMax = $this->config->get('richie_cinema.price_max');

        if (! is_int($priceMin) || $priceMin < 1) {
            $violations[] = 'richie_cinema.price_min must be an integer >= 1';
        }

        if (! is_int($priceMax) || $priceMax < 1) {
            $violations[] = 'richie_cinema.price_max must be an integer >= 1';
        }

        if (is_int($priceMin) && is_int($priceMax) && $priceMin >= $priceMax) {
            $violations[] = 'richie_cinema.price_min must be less than richie_cinema.price_max';
        }

        foreach (self::BOOLEAN_KEYS as $key) {
            if (! is_bool($this->config->get($key))) {
                $violations[] = sprintf('%s must be a boolean', $key);
            }
        }
    }

    /**
     * @param  list<string>  $violations
     */
    private function validateProductionInvariants(array &$violations, bool $allowDemoAccountPassword): void
    {
        if ($this->config->get('app.debug') !== false) {
            $violations[] = 'app.debug must be false in production';
        }

        $this->validateSessionCookie($violations);
        $this->validateHashing($violations);
        $this->validateSecrets($violations);
        $this->validatePasswords($violations);

        if (! is_bool($this->config->get('richie_cinema.payment.simulation'))) {
            $violations[] = 'richie_cinema.payment.simulation must be an explicit boolean in production';
        }

        if ($this->config->get('richie_cinema.demo.seed_staff') !== false) {
            $violations[] = 'richie_cinema.demo.seed_staff must be false in production';
        }

        $demoPassword = $this->config->get('richie_cinema.demo.account_password');
        if (! $allowDemoAccountPassword && is_string($demoPassword) && trim($demoPassword) !== '') {
            $violations[] = 'richie_cinema.demo.account_password must not be set in production';
        } elseif (! $allowDemoAccountPassword && $demoPassword !== null && $demoPassword !== '') {
            $violations[] = 'richie_cinema.demo.account_password must not be set in production';
        }

        if ($this->config->get('app.timezone') !== 'UTC') {
            $violations[] = 'app.timezone must be UTC in production';
        }
    }

    /**
     * @param  list<string>  $violations
     */
    private function validateSessionCookie(array &$violations): void
    {
        if ($this->config->get('session.secure') !== true) {
            $violations[] = 'session.secure must be true in production';
        }

        if ($this->config->get('session.http_only') !== true) {
            $violations[] = 'session.http_only must be true in production';
        }

        $cookie = $this->config->get('session.cookie');
        if (! is_string($cookie) || ! str_starts_with($cookie, '__Host-')) {
            $violations[] = 'session.cookie must start with __Host- in production';
        }

        if ($this->config->get('session.path') !== '/') {
            $violations[] = 'session.path must be / in production';
        }

        $domain = $this->config->get('session.domain');
        if ($domain !== null && $domain !== '') {
            $violations[] = 'session.domain must be null in production';
        }
    }

    /**
     * @param  list<string>  $violations
     */
    private function validateHashing(array &$violations): void
    {
        if ($this->config->get('hashing.driver') !== 'argon2id') {
            $violations[] = 'hashing.driver must be argon2id in production';
        }

        $isArgon2idAvailable = $this->argon2idAvailable !== null
            ? ($this->argon2idAvailable)()
            : defined('PASSWORD_ARGON2ID');

        if ($isArgon2idAvailable !== true) {
            $violations[] = 'PASSWORD_ARGON2ID must be available in PHP build in production';
        }
    }

    /**
     * @param  list<string>  $violations
     */
    private function validateSecrets(array &$violations): void
    {
        $this->validateAppKey($this->config->get('app.key'), $violations);
        $this->validateRequiredSecret('richie_cinema.payment.webhook_secret', $this->config->get('richie_cinema.payment.webhook_secret'), $violations);
        $this->validateRequiredSecret('richie_cinema.ticket.token_key', $this->config->get('richie_cinema.ticket.token_key'), $violations);

        $previousWebhookSecret = $this->config->get('richie_cinema.payment.webhook_secret_previous');
        if ($previousWebhookSecret !== null && $previousWebhookSecret !== '') {
            $this->validateRequiredSecret('richie_cinema.payment.webhook_secret_previous', $previousWebhookSecret, $violations);
        }
    }

    /**
     * @param  list<string>  $violations
     */
    private function validateAppKey(mixed $value, array &$violations): void
    {
        if (! is_string($value) || trim($value) === '') {
            $violations[] = 'app.key must be set in production';

            return;
        }

        $trimmed = trim($value);
        $raw = $trimmed;

        if (str_starts_with($trimmed, 'base64:')) {
            $decoded = base64_decode(substr($trimmed, 7), true);

            if ($decoded === false) {
                $violations[] = 'app.key must be valid base64 in production';

                return;
            }

            $raw = $decoded;
        }

        if (strlen($raw) < 32) {
            $violations[] = 'app.key must be at least 32 bytes in production';

            return;
        }

        if ($this->isWeakOrPlaceholderSecret($trimmed) || $this->isWeakOrPlaceholderSecret($raw)) {
            $violations[] = 'app.key must not use an example or uniform value in production';
        }
    }

    /**
     * @param  list<string>  $violations
     */
    private function validateRequiredSecret(string $key, mixed $value, array &$violations): void
    {
        if (! is_string($value) || trim($value) === '') {
            $violations[] = sprintf('%s must be set in production', $key);

            return;
        }

        $trimmed = trim($value);

        if (strlen($trimmed) < 32) {
            $violations[] = sprintf('%s must be at least 32 characters in production', $key);

            return;
        }

        if ($this->isWeakOrPlaceholderSecret($trimmed)) {
            $violations[] = sprintf('%s must not use an example or uniform value in production', $key);
        }
    }

    private function isWeakOrPlaceholderSecret(string $secret): bool
    {
        $bytes = str_split($secret);
        if (count(array_unique($bytes)) <= 1) {
            return true;
        }

        $lower = strtolower($secret);

        foreach (self::PLACEHOLDER_MARKERS as $marker) {
            if (str_contains($lower, $marker)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $violations
     */
    private function validatePasswords(array &$violations): void
    {
        $defaultConnection = $this->config->get('database.default');
        $dbPassword = is_string($defaultConnection)
            ? $this->config->get(sprintf('database.connections.%s.password', $defaultConnection))
            : null;

        if (! is_string($dbPassword) || trim($dbPassword) === '') {
            $violations[] = 'database password must not be empty in production';
        }

        $redisPassword = $this->config->get('database.redis.default.password');

        if (! is_string($redisPassword) || trim($redisPassword) === '') {
            $violations[] = 'redis password must not be empty in production';
        }
    }
}
