<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentWebhookOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $event_id
 * @property int|null $payment_attempt_id
 * @property string $event_type
 * @property PaymentWebhookOutcome $outcome
 * @property array<string, mixed> $payload
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $processed_at
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'event_id',
    'payment_attempt_id',
    'event_type',
    'outcome',
    'payload',
    'received_at',
    'processed_at',
])]
class PaymentWebhookEvent extends Model
{
    public const ?string UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'outcome' => PaymentWebhookOutcome::class,
            'payload' => 'array',
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<PaymentAttempt, $this>
     */
    public function paymentAttempt(): BelongsTo
    {
        return $this->belongsTo(PaymentAttempt::class);
    }
}
