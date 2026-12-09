<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AuditCategory;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class AuditLogger
{
    /**
     * @var list<string>
     */
    private const SENSITIVE_KEY_MARKERS = [
        'password',
        'token',
        'secret',
        'code',
        'recovery',
        'two_factor',
        'authorization',
        'cookie',
        'credential',
        'qr',
        'raw_email',
    ];

    public function emailHmac(string $email): string
    {
        $key = config('app.key');

        return hash_hmac('sha256', Str::lower(trim($email)), is_string($key) ? $key : '');
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function log(
        AuditCategory $category,
        string $event,
        ?User $actor = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?int $cinemaId = null,
        ?Request $request = null,
        ?array $metadata = null,
    ): AuditLog {
        return AuditLog::query()->create([
            'occurred_at' => now(),
            'category' => $category,
            'event' => $this->truncate($event, 60) ?? '',
            'actor_user_id' => $actor?->id,
            'actor_role' => $actor?->role,
            'cinema_id' => $cinemaId,
            'subject_type' => $this->truncate($subjectType, 60),
            'subject_id' => $subjectId,
            'ip_address' => $this->truncate($request?->ip(), 45),
            'user_agent' => $this->truncate($request?->userAgent(), 255),
            'request_id' => $this->resolveRequestId($request),
            'metadata' => $metadata !== null ? $this->sanitizeMetadata($metadata) : null,
        ]);
    }

    private function resolveRequestId(?Request $request): ?string
    {
        if ($request === null) {
            return null;
        }

        $attribute = $request->attributes->get('request_id');
        if (is_string($attribute) && $attribute !== '') {
            return $this->truncate($attribute, 64);
        }

        return $this->truncate($request->header('X-Request-Id'), 64);
    }

    private function truncate(?string $value, int $maxLength): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Str::substr($value, 0, $maxLength);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function sanitizeMetadata(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitizeMetadata($value);

                continue;
            }

            if (is_string($value) && $this->isSensitiveValue($value)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }

    private function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);

        foreach (self::SENSITIVE_KEY_MARKERS as $marker) {
            if (str_contains($lower, $marker)) {
                return true;
            }
        }

        return false;
    }

    private function isSensitiveValue(string $value): bool
    {
        return str_contains($value, '$argon2id$') || str_starts_with($value, 'RC1.');
    }
}
