<?php

declare(strict_types=1);

namespace App\Logging;

use Throwable;

/**
 * Redacts sensitive keys, secret value patterns, and URL path segments across logs and audit metadata.
 */
final class LogRedactor
{
    public const string REDACTED = '[REDACTED]';

    /**
     * @var list<string>
     */
    private const SENSITIVE_KEY_CONTAINS = [
        'password',
        'token',
        'authorization',
        'cookie',
        'secret',
        'two_factor',
        'recovery_code',
        'idempotency_key',
        'x_richiecinema_signature',
        'credential',
        'api_key',
        'private_key',
        'app_key',
        'qr',
    ];

    /**
     * @var list<string>
     */
    private const SENSITIVE_EXACT_KEYS = [
        'code',
        'value',
        'email',
        'raw_email',
        'user_email',
        'old_email',
        'new_email',
        'name',
        'user_name',
        'full_name',
        'totp_code',
        'verification_code',
        'otp_code',
        'ticket_code',
        'recovery_codes',
    ];

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function redactArray(array $data): array
    {
        $redacted = [];

        foreach ($data as $key => $value) {
            $stringKey = is_string($key) ? $key : null;
            $isSafeIdentifier = $stringKey !== null && $this->isSafeIdentifier($stringKey);

            if ($stringKey !== null && ! $isSafeIdentifier && $this->isSensitiveKey($stringKey)) {
                $redacted[$key] = self::REDACTED;

                continue;
            }

            if (is_array($value)) {
                $redacted[$key] = $this->redactArray($value);

                continue;
            }

            if (is_string($value)) {
                $redacted[$key] = $this->redactString($value, allowOpaqueId: $isSafeIdentifier);

                continue;
            }

            if ($value instanceof Throwable) {
                $redacted[$key] = $value;

                continue;
            }

            $redacted[$key] = $value;
        }

        return $redacted;
    }

    /**
     * Redact string fields within an already-normalized exception structure while preserving numeric codes.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function redactNormalizedException(array $data): array
    {
        $redacted = [];

        foreach ($data as $key => $value) {
            if ($key === 'code' && is_int($value)) {
                $redacted[$key] = $value;

                continue;
            }

            if (is_array($value)) {
                $redacted[$key] = $this->redactNormalizedException($value);

                continue;
            }

            if (is_string($value)) {
                $redacted[$key] = $this->redactString($value);

                continue;
            }

            $redacted[$key] = $value;
        }

        return $redacted;
    }

    public function redactString(string $value, bool $allowOpaqueId = false): string
    {
        $patterns = [
            '/RC1\.[A-Z2-7]{32}/',
            '/\$argon2id\$[^\s"\']+/',
            '/\b(?:Bearer|Basic)\s+[A-Za-z0-9._~+\/-]+=*/i',
            '/\bbase64:[A-Za-z0-9+\/=]{24,}/',
            '/\beyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\b/',
            '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}\b/',
        ];

        $result = preg_replace($patterns, self::REDACTED, $value) ?? $value;

        // Redact quoted JSON/object sensitive fields and key=value pairs inside serialized strings.
        $result = preg_replace(
            '/(["\']?(?:password|password_confirmation|current_password|token|authorization|cookie|set-cookie|secret|two_factor_secret|two_factor_recovery_codes|recovery_code|idempotency_key|x-richiecinema-signature|api_key|private_key|app_key|credential)["\']?\s*:\s*)(?:"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')/i',
            '$1"'.self::REDACTED.'"',
            $result,
        ) ?? $result;

        $result = preg_replace(
            '/(\b(?:password|password_confirmation|current_password|token|secret|recovery_code|idempotency_key|value)=)([^\s&;"\']+)/i',
            '$1'.self::REDACTED,
            $result,
        ) ?? $result;

        if (! $allowOpaqueId) {
            $result = preg_replace('/\b[a-fA-F0-9]{40,}\b/', self::REDACTED, $result) ?? $result;
            $result = $this->redactOpaqueCredentials($result);
        }

        return $result;
    }

    private function redactOpaqueCredentials(string $value): string
    {
        return preg_replace_callback(
            '/(?<![A-Za-z0-9+\/_=-])([A-Za-z0-9+\/_-]{32,}={0,2})(\.[A-Za-z0-9]+)?(?![A-Za-z0-9+\/_=-])/',
            static function (array $matches): string {
                $fullMatch = $matches[0];
                $token = $matches[1];
                $extension = $matches[2] ?? '';

                if (
                    $extension !== ''
                    || str_starts_with($token, '/')
                    || preg_match('#^(?:app|bootstrap|config|database|docker|public|resources|routes|storage|tests|vendor)/#', $token) === 1
                    || preg_match('/^(?:[a-z0-9_-]+\/)+[a-z0-9_-]+$/', $token) === 1
                ) {
                    return $fullMatch;
                }

                $hasUpper = preg_match('/[A-Z]/', $token) === 1;
                $hasLower = preg_match('/[a-z]/', $token) === 1;

                if (! $hasUpper || ! $hasLower) {
                    return $fullMatch;
                }

                // Pure alphabetic strings require high uppercase density so PascalCase class names stay readable.
                if (preg_match('/^[A-Za-z]+$/', $token) === 1 && preg_match_all('/[A-Z]/', $token) < 8) {
                    return $fullMatch;
                }

                return self::REDACTED;
            },
            $value,
        ) ?? $value;
    }

    public function maskPath(string $path): string
    {
        $pathWithoutQuery = explode('?', $path, 2)[0];

        $masked = preg_replace([
            '#^/reset-password/[^/]+#',
            '#^/email/verify/[^/]+/[^/]+#',
            '#^/invitations/[^/]+/accept#',
            '#RC1\.[A-Z2-7]{32}#',
        ], [
            '/reset-password/[masked]',
            '/email/verify/[masked]/[masked]',
            '/invitations/[masked]/accept',
            '[masked]',
        ], $pathWithoutQuery);

        return $masked ?? $pathWithoutQuery;
    }

    public function shouldRedactKey(string $key): bool
    {
        return ! $this->isSafeIdentifier($key) && $this->isSensitiveKey($key);
    }

    public function isSafeIdentifier(string $key): bool
    {
        $normalized = strtolower(str_replace('-', '_', $key));

        return $normalized === 'request_id'
            || str_ends_with($normalized, '_hmac')
            || str_ends_with($normalized, '_ulid');
    }

    private function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower(str_replace('-', '_', $key));

        if (in_array($normalized, self::SENSITIVE_EXACT_KEYS, true)) {
            return true;
        }

        foreach (self::SENSITIVE_KEY_CONTAINS as $marker) {
            if (str_contains($normalized, $marker)) {
                return true;
            }
        }

        return false;
    }
}
