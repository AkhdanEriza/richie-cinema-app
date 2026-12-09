<?php

declare(strict_types=1);

use App\Support\ConfigGuard;
use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Log;

/**
 * @param  array<string, mixed>  $overrides
 */
function makeConfigRepository(array $overrides = []): Repository
{
    $config = new Repository([
        'app' => [
            'env' => 'production',
            'debug' => false,
            'timezone' => 'UTC',
            'key' => 'base64:'.base64_encode(str_repeat('ab', 16)),
        ],
        'session' => [
            'secure' => true,
            'http_only' => true,
            'cookie' => '__Host-richie_cinema_session',
            'path' => '/',
            'domain' => null,
        ],
        'hashing' => [
            'driver' => 'argon2id',
        ],
        'database' => [
            'default' => 'mysql',
            'connections' => [
                'mysql' => [
                    'password' => str_repeat('db', 8),
                ],
            ],
            'redis' => [
                'default' => [
                    'password' => str_repeat('rd', 8),
                ],
            ],
        ],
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
            'payment' => [
                'simulation' => true,
                'webhook_url' => 'http://nginx/webhooks/payment',
                'webhook_secret' => str_repeat('ab', 32),
                'webhook_secret_previous' => null,
            ],
            'ticket' => [
                'token_key' => str_repeat('cd', 32),
            ],
            'demo' => [
                'mode' => false,
                'seed_staff' => false,
                'account_password' => null,
            ],
        ],
    ]);

    foreach ($overrides as $key => $value) {
        $config->set($key, $value);
    }

    return $config;
}

it('passes valid production configuration and rejects insecure production invariants', function () {
    $guard = new ConfigGuard(makeConfigRepository(), static fn (): bool => true);
    $guard->validate();

    Log::spy();

    $debugGuard = new ConfigGuard(makeConfigRepository(['app.debug' => true]), static fn (): bool => true);

    expect(fn () => $debugGuard->validate())
        ->toThrow(RuntimeException::class, 'app.debug');

    Log::shouldHaveReceived('critical')->once();
})->group('T-CF-01');

it('rejects insecure session, timezone, password, payment flag, and demo invariants in production', function (string $key, mixed $value, string $expectedMessage) {
    $guard = new ConfigGuard(makeConfigRepository([$key => $value]), static fn (): bool => true);

    expect(fn () => $guard->validate())
        ->toThrow(RuntimeException::class, $expectedMessage);
})->with([
    'insecure session cookie' => ['session.secure', false, 'session.secure'],
    'non-httponly session cookie' => ['session.http_only', false, 'session.http_only'],
    'cookie missing __Host- prefix' => ['session.cookie', 'richie_cinema_session', 'session.cookie'],
    'cookie path not root' => ['session.path', '/app', 'session.path'],
    'cookie domain set' => ['session.domain', 'richie-cinema.test', 'session.domain'],
    'non-utc timezone' => ['app.timezone', 'Asia/Jakarta', 'app.timezone'],
    'empty db password' => ['database.connections.mysql.password', '', 'database password'],
    'empty redis password' => ['database.redis.default.password', '   ', 'redis password'],
    'null payment simulation flag' => ['richie_cinema.payment.simulation', null, 'richie_cinema.payment.simulation'],
    'string payment simulation flag' => ['richie_cinema.payment.simulation', 'true', 'richie_cinema.payment.simulation'],
    'seed demo staff enabled' => ['richie_cinema.demo.seed_staff', true, 'richie_cinema.demo.seed_staff'],
    'demo account password set' => ['richie_cinema.demo.account_password', str_repeat('dm', 8), 'richie_cinema.demo.account_password'],
])->group('T-CF-01');

it('allows demo account password in production only when explicitly permitted for seeding', function () {
    $guard = new ConfigGuard(
        makeConfigRepository(['richie_cinema.demo.account_password' => str_repeat('dm', 8)]),
        static fn (): bool => true,
    );

    $guard->validate(enforceProductionInvariants: true, allowDemoAccountPassword: true);

    expect(true)->toBeTrue();
})->group('T-CF-01');

it('rejects missing, short, uniform, or example secrets in production without leaking values', function (string $key, mixed $secret, string $expectedMessage) {
    $guard = new ConfigGuard(makeConfigRepository([$key => $secret]), static fn (): bool => true);

    try {
        $guard->validate();
        $this->fail('Expected RuntimeException was not thrown.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toContain($expectedMessage);

        if (is_string($secret) && trim($secret) !== '') {
            expect($exception->getMessage())->not->toContain($secret);
        }
    }
})->with([
    'empty app.key' => ['app.key', '', 'app.key'],
    'invalid base64 app.key' => ['app.key', 'base64:%%%invalid%%%', 'app.key'],
    'short base64 app.key' => ['app.key', 'base64:'.base64_encode(str_repeat('ab', 6)), 'app.key'],
    'uniform app.key' => ['app.key', 'base64:'.base64_encode(str_repeat('A', 32)), 'app.key'],
    'example app.key' => ['app.key', 'base64:'.base64_encode('example-'.str_repeat('ab', 12)), 'app.key'],
    'empty webhook secret' => ['richie_cinema.payment.webhook_secret', null, 'richie_cinema.payment.webhook_secret'],
    'short webhook secret' => ['richie_cinema.payment.webhook_secret', str_repeat('ab', 4), 'richie_cinema.payment.webhook_secret'],
    'uniform webhook secret' => ['richie_cinema.payment.webhook_secret', str_repeat('f', 64), 'richie_cinema.payment.webhook_secret'],
    'placeholder webhook secret' => ['richie_cinema.payment.webhook_secret', 'changeme-'.str_repeat('ab', 14), 'richie_cinema.payment.webhook_secret'],
    'short previous webhook secret' => ['richie_cinema.payment.webhook_secret_previous', 'too-short', 'richie_cinema.payment.webhook_secret_previous'],
    'empty ticket token key' => ['richie_cinema.ticket.token_key', '', 'richie_cinema.ticket.token_key'],
    'short ticket token key' => ['richie_cinema.ticket.token_key', str_repeat('cd', 4), 'richie_cinema.ticket.token_key'],
    'placeholder ticket token key' => ['richie_cinema.ticket.token_key', 'placeholder-'.str_repeat('ab', 12), 'richie_cinema.ticket.token_key'],
])->group('T-CF-02');

it('rejects production boot when hashing driver is not argon2id or argon2id is unavailable', function () {
    $bcryptGuard = new ConfigGuard(makeConfigRepository(['hashing.driver' => 'bcrypt']), static fn (): bool => true);

    expect(fn () => $bcryptGuard->validate())
        ->toThrow(RuntimeException::class, 'hashing.driver');

    $unavailableGuard = new ConfigGuard(makeConfigRepository(), static fn (): bool => false);

    expect(fn () => $unavailableGuard->validate())
        ->toThrow(RuntimeException::class, 'PASSWORD_ARGON2ID');
})->group('T-CF-03');

it('rejects out-of-range or invalid-type richie_cinema configuration values', function (string $key, mixed $value, string $expectedKey) {
    $guard = new ConfigGuard(makeConfigRepository([
        'app.env' => 'local',
        $key => $value,
    ]));

    expect(fn () => $guard->validate())
        ->toThrow(RuntimeException::class, $expectedKey);
})->with([
    'seat_hold_minutes below min' => ['richie_cinema.seat_hold_minutes', 2, 'richie_cinema.seat_hold_minutes'],
    'seat_hold_minutes above max' => ['richie_cinema.seat_hold_minutes', 31, 'richie_cinema.seat_hold_minutes'],
    'seat_hold_minutes non-int' => ['richie_cinema.seat_hold_minutes', '10', 'richie_cinema.seat_hold_minutes'],
    'max_seats_per_booking below min' => ['richie_cinema.max_seats_per_booking', 0, 'richie_cinema.max_seats_per_booking'],
    'max_seats_per_booking above max' => ['richie_cinema.max_seats_per_booking', 11, 'richie_cinema.max_seats_per_booking'],
    'booking_close_minutes_before below min' => ['richie_cinema.booking_close_minutes_before', -1, 'richie_cinema.booking_close_minutes_before'],
    'booking_close_minutes_before above max' => ['richie_cinema.booking_close_minutes_before', 61, 'richie_cinema.booking_close_minutes_before'],
    'max_pending_bookings_per_user below min' => ['richie_cinema.max_pending_bookings_per_user', 0, 'richie_cinema.max_pending_bookings_per_user'],
    'max_pending_bookings_per_user above max' => ['richie_cinema.max_pending_bookings_per_user', 11, 'richie_cinema.max_pending_bookings_per_user'],
    'seat_poll_interval_seconds below min' => ['richie_cinema.seat_poll_interval_seconds', 4, 'richie_cinema.seat_poll_interval_seconds'],
    'seat_poll_interval_seconds above max' => ['richie_cinema.seat_poll_interval_seconds', 61, 'richie_cinema.seat_poll_interval_seconds'],
    'payment_attempt_minutes below min' => ['richie_cinema.payment_attempt_minutes', 1, 'richie_cinema.payment_attempt_minutes'],
    'payment_attempt_minutes above max' => ['richie_cinema.payment_attempt_minutes', 31, 'richie_cinema.payment_attempt_minutes'],
    'payment_status_poll_seconds below min' => ['richie_cinema.payment_status_poll_seconds', 0, 'richie_cinema.payment_status_poll_seconds'],
    'payment_status_poll_seconds above max' => ['richie_cinema.payment_status_poll_seconds', 11, 'richie_cinema.payment_status_poll_seconds'],
    'webhook_max_age_seconds below min' => ['richie_cinema.webhook_max_age_seconds', 59, 'richie_cinema.webhook_max_age_seconds'],
    'webhook_max_age_seconds above max' => ['richie_cinema.webhook_max_age_seconds', 901, 'richie_cinema.webhook_max_age_seconds'],
    'webhook_max_body_bytes below min' => ['richie_cinema.webhook_max_body_bytes', 1023, 'richie_cinema.webhook_max_body_bytes'],
    'webhook_max_body_bytes above max' => ['richie_cinema.webhook_max_body_bytes', 65537, 'richie_cinema.webhook_max_body_bytes'],
    'ticket_validation_window_before_minutes below min' => ['richie_cinema.ticket_validation_window_before_minutes', -1, 'richie_cinema.ticket_validation_window_before_minutes'],
    'ticket_validation_window_before_minutes above max' => ['richie_cinema.ticket_validation_window_before_minutes', 181, 'richie_cinema.ticket_validation_window_before_minutes'],
    'ticket_manual_fail_limit_per_minute below min' => ['richie_cinema.ticket_manual_fail_limit_per_minute', 2, 'richie_cinema.ticket_manual_fail_limit_per_minute'],
    'ticket_manual_fail_limit_per_minute above max' => ['richie_cinema.ticket_manual_fail_limit_per_minute', 31, 'richie_cinema.ticket_manual_fail_limit_per_minute'],
    'showtime_cleaning_gap_minutes below min' => ['richie_cinema.showtime_cleaning_gap_minutes', -1, 'richie_cinema.showtime_cleaning_gap_minutes'],
    'showtime_cleaning_gap_minutes above max' => ['richie_cinema.showtime_cleaning_gap_minutes', 61, 'richie_cinema.showtime_cleaning_gap_minutes'],
    'showtime_max_days_ahead below min' => ['richie_cinema.showtime_max_days_ahead', 6, 'richie_cinema.showtime_max_days_ahead'],
    'showtime_max_days_ahead above max' => ['richie_cinema.showtime_max_days_ahead', 366, 'richie_cinema.showtime_max_days_ahead'],
    'catalog_max_days_ahead below min' => ['richie_cinema.catalog_max_days_ahead', 6, 'richie_cinema.catalog_max_days_ahead'],
    'catalog_max_days_ahead above max' => ['richie_cinema.catalog_max_days_ahead', 91, 'richie_cinema.catalog_max_days_ahead'],
    'report_max_days below min' => ['richie_cinema.report_max_days', 30, 'richie_cinema.report_max_days'],
    'report_max_days above max' => ['richie_cinema.report_max_days', 732, 'richie_cinema.report_max_days'],
    'report_export_max_rows below min' => ['richie_cinema.report_export_max_rows', 999, 'richie_cinema.report_export_max_rows'],
    'report_export_max_rows above max' => ['richie_cinema.report_export_max_rows', 200001, 'richie_cinema.report_export_max_rows'],
    'price_min non-positive' => ['richie_cinema.price_min', 0, 'richie_cinema.price_min'],
    'price_min equals price_max' => ['richie_cinema.price_min', 1000000, 'richie_cinema.price_min'],
    'price_max below price_min' => ['richie_cinema.price_max', 500, 'richie_cinema.price_min'],
    'demo_rolling_showtimes non-bool' => ['richie_cinema.demo_rolling_showtimes', 'false', 'richie_cinema.demo_rolling_showtimes'],
    'demo.mode non-bool' => ['richie_cinema.demo.mode', 1, 'richie_cinema.demo.mode'],
    'demo.seed_staff non-bool' => ['richie_cinema.demo.seed_staff', '0', 'richie_cinema.demo.seed_staff'],
])->group('T-CF-04');

it('accepts exact boundary values and normalizes integer strings safely', function () {
    expect(ConfigGuard::normalizeInt('10'))->toBe(10)
        ->and(ConfigGuard::normalizeInt(' -5 '))->toBe(-5)
        ->and(ConfigGuard::normalizeInt('10.5'))->toBe('10.5')
        ->and(ConfigGuard::normalizeInt('abc'))->toBe('abc')
        ->and(ConfigGuard::normalizeInt(''))->toBe('')
        ->and(ConfigGuard::normalizeInt(true))->toBeTrue();

    $minGuard = new ConfigGuard(makeConfigRepository([
        'app.env' => 'local',
        'richie_cinema.seat_hold_minutes' => 3,
        'richie_cinema.max_seats_per_booking' => 1,
        'richie_cinema.booking_close_minutes_before' => 0,
        'richie_cinema.max_pending_bookings_per_user' => 1,
        'richie_cinema.seat_poll_interval_seconds' => 5,
        'richie_cinema.payment_attempt_minutes' => 2,
        'richie_cinema.payment_status_poll_seconds' => 1,
        'richie_cinema.webhook_max_age_seconds' => 60,
        'richie_cinema.webhook_max_body_bytes' => 1024,
        'richie_cinema.ticket_validation_window_before_minutes' => 0,
        'richie_cinema.ticket_manual_fail_limit_per_minute' => 3,
        'richie_cinema.showtime_cleaning_gap_minutes' => 0,
        'richie_cinema.showtime_max_days_ahead' => 7,
        'richie_cinema.catalog_max_days_ahead' => 7,
        'richie_cinema.price_min' => 1,
        'richie_cinema.price_max' => 2,
        'richie_cinema.report_max_days' => 31,
        'richie_cinema.report_export_max_rows' => 1000,
    ]));

    $minGuard->validate();

    $maxGuard = new ConfigGuard(makeConfigRepository([
        'app.env' => 'local',
        'richie_cinema.seat_hold_minutes' => 30,
        'richie_cinema.max_seats_per_booking' => 10,
        'richie_cinema.booking_close_minutes_before' => 60,
        'richie_cinema.max_pending_bookings_per_user' => 10,
        'richie_cinema.seat_poll_interval_seconds' => 60,
        'richie_cinema.payment_attempt_minutes' => 30,
        'richie_cinema.payment_status_poll_seconds' => 10,
        'richie_cinema.webhook_max_age_seconds' => 900,
        'richie_cinema.webhook_max_body_bytes' => 65536,
        'richie_cinema.ticket_validation_window_before_minutes' => 180,
        'richie_cinema.ticket_manual_fail_limit_per_minute' => 30,
        'richie_cinema.showtime_cleaning_gap_minutes' => 60,
        'richie_cinema.showtime_max_days_ahead' => 365,
        'richie_cinema.catalog_max_days_ahead' => 90,
        'richie_cinema.report_max_days' => 731,
        'richie_cinema.report_export_max_rows' => 200000,
    ]));

    $maxGuard->validate();

    expect(true)->toBeTrue();
})->group('T-CF-04');
