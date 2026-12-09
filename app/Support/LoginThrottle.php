<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AuditCategory;
use App\Models\User;
use App\Notifications\LoginBurstAlertNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

final class LoginThrottle
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function pairKey(string $email, string $ip): string
    {
        return 'pair|'.$this->auditLogger->emailHmac($email).'|'.$ip;
    }

    public function ipKey(string $ip): string
    {
        return 'ip|'.$ip;
    }

    public function emailKey(string $email): string
    {
        return 'email|'.$this->auditLogger->emailHmac($email);
    }

    public function pairLockRemainingSeconds(string $email, string $ip): int
    {
        $lockKey = $this->pairLockCacheKey($email, $ip);
        $lockedUntil = $this->parseCachedInt(Cache::get($lockKey));
        $nowTimestamp = now()->getTimestamp();

        if ($lockedUntil !== null && $lockedUntil > $nowTimestamp) {
            return $lockedUntil - $nowTimestamp;
        }

        if ($lockedUntil !== null) {
            Cache::lock($this->pairOperationLockKey($email, $ip), 5)->block(3, function () use ($lockKey): void {
                $currentLockedUntil = $this->parseCachedInt(Cache::get($lockKey));

                if ($currentLockedUntil !== null && $currentLockedUntil <= now()->getTimestamp()) {
                    Cache::forget($lockKey);
                }
            });
        }

        return 0;
    }

    public function recordPairFailure(string $email, string $ip): void
    {
        Cache::lock($this->pairOperationLockKey($email, $ip), 5)->block(3, function () use ($email, $ip): void {
            $failuresKey = $this->pairFailuresCacheKey($email, $ip);
            $state = Cache::get($failuresKey);
            $nowTimestamp = now()->getTimestamp();
            $windowEndsAt = now()->addMinutes(15)->getTimestamp();

            if (
                ! is_array($state)
                || ! is_int($state['count'] ?? null)
                || ! is_int($state['expires_at'] ?? null)
                || $state['expires_at'] <= $nowTimestamp
            ) {
                Cache::put($failuresKey, ['count' => 1, 'expires_at' => $windowEndsAt], now()->addMinutes(15));

                return;
            }

            $nextCount = $state['count'] + 1;

            if ($nextCount >= 10) {
                Cache::put($this->pairLockCacheKey($email, $ip), $windowEndsAt, now()->addMinutes(15));
                Cache::forget($failuresKey);

                return;
            }

            Cache::put($failuresKey, ['count' => $nextCount, 'expires_at' => $state['expires_at']], now()->addMinutes(15));
        });
    }

    public function clearPair(string $email, string $ip): void
    {
        Cache::lock($this->pairOperationLockKey($email, $ip), 5)->block(3, function () use ($email, $ip): void {
            Cache::forget($this->pairFailuresCacheKey($email, $ip));
            Cache::forget($this->pairLockCacheKey($email, $ip));
            RateLimiter::clear('login:'.$this->pairKey($email, $ip));
        });
    }

    public function handleEmailBurst(string $email, Request $request): void
    {
        $emailHmac = $this->auditLogger->emailHmac($email);

        $this->auditLogger->log(
            category: AuditCategory::Auth,
            event: 'auth.login_throttled',
            request: $request,
            metadata: [
                'email_hmac' => $emailHmac,
                'layer' => 'email_hourly',
            ],
        );

        Cache::lock('login:burst-lock:'.$emailHmac, 5)->block(3, function () use ($email, $emailHmac, $request): void {
            $nowTimestamp = now()->getTimestamp();
            $notifyKey = 'login:burst-notified:'.$emailHmac;
            $auditKey = 'login:burst-audited:'.$emailHmac;

            $notifiedUntil = $this->parseCachedInt(Cache::get($notifyKey));

            if ($notifiedUntil !== null && $notifiedUntil > $nowTimestamp) {
                return;
            }

            $auditedUntil = $this->parseCachedInt(Cache::get($auditKey));

            if ($auditedUntil === null || $auditedUntil <= $nowTimestamp) {
                $this->auditLogger->log(
                    category: AuditCategory::Security,
                    event: 'security.login_burst_detected',
                    request: $request,
                    metadata: [
                        'email_hmac' => $emailHmac,
                    ],
                );

                Cache::put($auditKey, now()->addHour()->getTimestamp(), now()->addHour());
            }

            $user = User::query()->where('email', Str::lower(trim($email)))->first();

            if ($user !== null) {
                try {
                    $user->notify(new LoginBurstAlertNotification);
                } catch (Throwable $exception) {
                    Log::warning('Failed to enqueue login burst alert notification.', [
                        'email_hmac' => $emailHmac,
                        'exception' => $exception::class,
                    ]);

                    return;
                }
            }

            Cache::put($notifyKey, now()->addHour()->getTimestamp(), now()->addHour());
        });
    }

    private function pairOperationLockKey(string $email, string $ip): string
    {
        return 'login:pair-op:'.$this->auditLogger->emailHmac($email).'|'.$ip;
    }

    private function pairFailuresCacheKey(string $email, string $ip): string
    {
        return 'login:pair-failures:'.$this->auditLogger->emailHmac($email).'|'.$ip;
    }

    private function pairLockCacheKey(string $email, string $ip): string
    {
        return 'login:pair-lock:'.$this->auditLogger->emailHmac($email).'|'.$ip;
    }

    private function parseCachedInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return null;
    }
}
