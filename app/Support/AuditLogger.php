<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AuditCategory;
use App\Enums\OperationalEvent;
use App\Logging\LogRedactor;
use App\Logging\OperationalLogger;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

final class AuditLogger
{
    public function __construct(
        private readonly LogRedactor $redactor,
        private readonly OperationalLogger $operationalLogger,
    ) {}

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
        /** @var array<string, mixed>|null $sanitizedMetadata */
        $sanitizedMetadata = $metadata !== null ? $this->redactor->redactArray($metadata) : null;

        $auditLog = AuditLog::query()->create([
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
            'metadata' => $sanitizedMetadata,
        ]);

        $operationalEvent = OperationalEvent::tryFrom($event);

        if ($operationalEvent !== null && $operationalEvent->mirrorsFromAudit()) {
            $securityContext = $sanitizedMetadata ?? [];

            if ($actor !== null) {
                $securityContext['user_ulid'] = $actor->ulid;
                $securityContext['role'] = $actor->role->value;
            }

            if ($cinemaId !== null) {
                $securityContext['cinema_id'] = $cinemaId;
            }

            if ($subjectType !== null) {
                $securityContext['subject_type'] = $this->truncate($subjectType, 60);
            }

            if ($subjectId !== null) {
                $securityContext['subject_id'] = $subjectId;
            }

            $this->operationalLogger->record($operationalEvent, $securityContext);
        }

        return $auditLog;
    }

    private function resolveRequestId(?Request $request): ?string
    {
        $attribute = $request?->attributes->get('request_id');

        if (is_string($attribute) && $attribute !== '') {
            return $this->truncate($attribute, 64);
        }

        $contextRequestId = Context::get('request_id');

        if (is_string($contextRequestId) && $contextRequestId !== '') {
            return $this->truncate($contextRequestId, 64);
        }

        return null;
    }

    private function truncate(?string $value, int $maxLength): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Str::substr($value, 0, $maxLength);
    }
}
