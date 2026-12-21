<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\PaymentStatus;
use App\Models\PaymentAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PaymentAttempt
 */
final class PaymentAttemptResource extends JsonResource
{
    public function __construct(
        PaymentAttempt $resource,
        private readonly ?CarbonImmutable $referenceNowUtc = null,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array{
     *     ulid: string,
     *     method: string,
     *     status: string,
     *     amount: int,
     *     expires_at: string,
     *     completed_at: string|null,
     *     gateway_reference: string|null,
     *     failure_reason: string|null,
     *     is_actionable: bool,
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var PaymentAttempt $attempt */
        $attempt = $this->resource;

        return self::format($attempt, $this->referenceNowUtc);
    }

    /**
     * @return array{
     *     ulid: string,
     *     method: string,
     *     status: string,
     *     amount: int,
     *     expires_at: string,
     *     completed_at: string|null,
     *     gateway_reference: string|null,
     *     failure_reason: string|null,
     *     is_actionable: bool,
     * }
     */
    public static function format(PaymentAttempt $attempt, ?CarbonImmutable $referenceNowUtc = null): array
    {
        $nowUtc = ($referenceNowUtc ?? CarbonImmutable::now('UTC'))->utc();

        return [
            'ulid' => $attempt->ulid,
            'method' => $attempt->method->value,
            'status' => $attempt->status->value,
            'amount' => $attempt->amount,
            'expires_at' => (string) $attempt->expires_at->utc()->toIso8601String(),
            'completed_at' => $attempt->completed_at !== null ? (string) $attempt->completed_at->utc()->toIso8601String() : null,
            'gateway_reference' => $attempt->gateway_reference,
            'failure_reason' => $attempt->failure_reason,
            'is_actionable' => $attempt->status === PaymentStatus::Initiated && $attempt->expires_at->gt($nowUtc),
        ];
    }
}
