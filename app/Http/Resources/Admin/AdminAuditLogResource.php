<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AuditLog
 */
final class AdminAuditLogResource extends JsonResource
{
    private bool $includeIpAddress = false;

    public function __construct(AuditLog $resource)
    {
        parent::__construct($resource);
    }

    public function withIpAddress(bool $includeIpAddress): self
    {
        $this->includeIpAddress = $includeIpAddress;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AuditLog $log */
        $log = $this->resource;

        $actor = null;
        if ($log->relationLoaded('actor') && $log->actor !== null) {
            $actor = [
                'ulid' => $log->actor->ulid,
                'name' => $log->actor->name,
                'role' => $log->actor->role->value,
            ];
        }

        $cinema = null;
        if ($log->relationLoaded('cinema') && $log->cinema !== null) {
            $cinema = [
                'slug' => $log->cinema->slug,
                'name' => $log->cinema->name,
            ];
        }

        $metadataText = null;
        if ($log->metadata !== null) {
            $encoded = json_encode($log->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $metadataText = $encoded !== false ? $encoded : null;
        }

        return [
            'occurred_at' => $log->occurred_at->utc()->toIso8601String(),
            'category' => $log->category->value,
            'event' => $log->event,
            'actor' => $actor,
            'actor_role' => $log->actor_role?->value,
            'cinema' => $cinema,
            'subject_type' => $log->subject_type !== null ? class_basename($log->subject_type) : null,
            'ip_address' => $this->includeIpAddress ? $log->ip_address : null,
            'request_id' => $log->request_id,
            'metadata_text' => $metadataText,
        ];
    }
}
