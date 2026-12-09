<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider as TwoFactorAuthenticationProviderContract;
use PragmaRX\Google2FA\Google2FA;
use SensitiveParameter;

final class TwoFactorAuthenticationProvider implements TwoFactorAuthenticationProviderContract
{
    public function __construct(
        private readonly Google2FA $engine,
    ) {}

    public function generateSecretKey(int $secretLength = 16): string
    {
        return $this->engine->generateSecretKey($secretLength);
    }

    /**
     * @param  string  $companyName
     * @param  string  $companyEmail
     * @param  string  $secret
     */
    public function qrCodeUrl($companyName, $companyEmail, $secret): string
    {
        return $this->engine->getQRCodeUrl((string) $companyName, (string) $companyEmail, (string) $secret);
    }

    /**
     * @param  string  $secret
     * @param  string  $code
     */
    public function verify(#[SensitiveParameter] $secret, #[SensitiveParameter] $code): bool
    {
        if ($secret === '' || preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        if (is_int($customWindow = config('fortify-options.two-factor-authentication.window'))) {
            $this->engine->setWindow($customWindow);
        }

        $appKey = config('app.key');
        $hmacKey = is_string($appKey) ? $appKey : '';
        $secretHmac = hash_hmac('sha256', $secret, $hmacKey);
        $cacheKey = 'auth:2fa-last-ts:'.$secretHmac;
        $lockKey = 'auth:2fa-lock:'.$secretHmac;

        return (bool) Cache::lock($lockKey, 5)->block(3, function () use ($secret, $code, $cacheKey): bool {
            $rawLast = Cache::get($cacheKey);
            $lastTimestamp = is_int($rawLast)
                ? $rawLast
                : (is_string($rawLast) && ctype_digit($rawLast) ? (int) $rawLast : null);

            $timestamp = $this->engine->verifyKeyNewer($secret, $code, $lastTimestamp);

            if ($timestamp === false) {
                return false;
            }

            $acceptedTimestamp = is_int($timestamp) ? $timestamp : $this->engine->getTimestamp();
            $window = max((int) $this->engine->getWindow(), 1);
            $ttlSeconds = max((2 * $window + 1) * $this->engine->getKeyRegeneration(), 120);

            Cache::put($cacheKey, $acceptedTimestamp, $ttlSeconds);

            return true;
        });
    }
}
