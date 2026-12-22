<?php

declare(strict_types=1);

namespace App\Enums;

enum OperationalEvent: string
{
    case AuthLoginFailed = 'auth.login_failed';
    case AuthLoginThrottled = 'auth.login_throttled';
    case AuthTwoFactorChallengeFailed = 'auth.two_factor_challenge_failed';
    case SecurityAccessDenied = 'security.access_denied';
    case SecurityLoginBurstDetected = 'security.login_burst_detected';
    case SecurityWebhookSignatureInvalid = 'security.webhook_signature_invalid';
    case SecurityWebhookStale = 'security.webhook_stale';
    case SecurityTicketWrongCinema = 'security.ticket_wrong_cinema';
    case PaymentLateSuccessAnomaly = 'payment.late_success_anomaly';
    case PaymentCallbackDeliveryFailed = 'payment.callback_delivery_failed';
    case BookingExpireFailed = 'booking.expire_failed';
    case DatabaseDeadlockRetriesExceeded = 'database.deadlock_retries_exceeded';
    case IntegrityCheckFailed = 'integrity.check_failed';
    case ConfigGuardBootRejected = 'config.boot_rejected';
    case RateLimiterStoreFailed = 'rate_limiter.store_failed';

    public function channel(): string
    {
        return match ($this) {
            self::AuthLoginFailed,
            self::AuthLoginThrottled,
            self::AuthTwoFactorChallengeFailed,
            self::SecurityAccessDenied,
            self::SecurityLoginBurstDetected,
            self::SecurityWebhookSignatureInvalid,
            self::SecurityWebhookStale,
            self::SecurityTicketWrongCinema,
            self::PaymentLateSuccessAnomaly,
            self::IntegrityCheckFailed => 'security',
            self::PaymentCallbackDeliveryFailed,
            self::BookingExpireFailed,
            self::DatabaseDeadlockRetriesExceeded,
            self::ConfigGuardBootRejected,
            self::RateLimiterStoreFailed => 'app',
        };
    }

    public function level(): string
    {
        return match ($this) {
            self::AuthLoginFailed,
            self::AuthLoginThrottled,
            self::AuthTwoFactorChallengeFailed,
            self::SecurityAccessDenied,
            self::SecurityLoginBurstDetected,
            self::SecurityWebhookSignatureInvalid,
            self::SecurityWebhookStale,
            self::SecurityTicketWrongCinema,
            self::PaymentLateSuccessAnomaly,
            self::RateLimiterStoreFailed => 'warning',
            self::PaymentCallbackDeliveryFailed,
            self::BookingExpireFailed,
            self::DatabaseDeadlockRetriesExceeded => 'error',
            self::IntegrityCheckFailed,
            self::ConfigGuardBootRejected => 'critical',
        };
    }

    public function mirrorsFromAudit(): bool
    {
        return match ($this) {
            self::AuthLoginFailed,
            self::AuthLoginThrottled,
            self::AuthTwoFactorChallengeFailed,
            self::SecurityAccessDenied,
            self::SecurityLoginBurstDetected,
            self::PaymentLateSuccessAnomaly => true,
            self::SecurityWebhookSignatureInvalid,
            self::SecurityWebhookStale,
            self::SecurityTicketWrongCinema,
            self::PaymentCallbackDeliveryFailed,
            self::BookingExpireFailed,
            self::DatabaseDeadlockRetriesExceeded,
            self::IntegrityCheckFailed,
            self::ConfigGuardBootRejected,
            self::RateLimiterStoreFailed => false,
        };
    }
}
