<?php

declare(strict_types=1);

use App\Support\ConfigGuard;

return [
    'seat_hold_minutes' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_SEAT_HOLD_MINUTES', 10)),
    'max_seats_per_booking' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_MAX_SEATS', 6)),
    'booking_close_minutes_before' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_BOOKING_CLOSE_MINUTES', 10)),
    'max_pending_bookings_per_user' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_MAX_PENDING', 3)),
    'seat_poll_interval_seconds' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_SEAT_POLL_SECONDS', 10)),
    'payment_attempt_minutes' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_PAYMENT_ATTEMPT_MINUTES', 8)),
    'payment_status_poll_seconds' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_PAYMENT_POLL_SECONDS', 2)),
    'webhook_max_age_seconds' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_WEBHOOK_MAX_AGE', 300)),
    'webhook_max_body_bytes' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_WEBHOOK_MAX_BODY', 8192)),
    'ticket_validation_window_before_minutes' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_TICKET_WINDOW_MINUTES', 60)),
    'ticket_manual_fail_limit_per_minute' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_TICKET_MANUAL_FAIL_LIMIT', 10)),
    'showtime_cleaning_gap_minutes' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_CLEANING_GAP_MINUTES', 15)),
    'showtime_max_days_ahead' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_SHOWTIME_MAX_DAYS', 90)),
    'catalog_max_days_ahead' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_CATALOG_MAX_DAYS', 30)),
    'price_min' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_PRICE_MIN', 1000)),
    'price_max' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_PRICE_MAX', 1000000)),
    'report_max_days' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_REPORT_MAX_DAYS', 366)),
    'report_export_max_rows' => ConfigGuard::normalizeInt(env('RICHIE_CINEMA_EXPORT_MAX_ROWS', 50000)),
    'trailer_allowed_hosts' => ['youtube.com', 'www.youtube.com', 'youtu.be', 'vimeo.com'],
    'demo_rolling_showtimes' => env('DEMO_ROLLING_SHOWTIMES', false),

    'payment' => [
        'simulation' => env('PAYMENT_SIMULATION'),
        'webhook_url' => env('WEBHOOK_URL'),
        'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET'),
        'webhook_secret_previous' => env('PAYMENT_WEBHOOK_SECRET_PREVIOUS'),
    ],

    'ticket' => [
        'token_key' => env('TICKET_TOKEN_KEY'),
    ],

    'demo' => [
        'mode' => env('DEMO_MODE', false),
        'seed_staff' => env('SEED_DEMO_STAFF', false),
        'account_password' => env('DEMO_ACCOUNT_PASSWORD'),
    ],

    'trusted_proxies' => env('TRUSTED_PROXIES'),
];
