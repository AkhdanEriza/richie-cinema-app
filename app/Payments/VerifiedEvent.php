<?php

declare(strict_types=1);

namespace App\Payments;

use Carbon\CarbonImmutable;

final readonly class VerifiedEvent
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $eventId,
        public string $type,
        public string $reference,
        public string $attemptUlid,
        public int $amount,
        public string $currency,
        public CarbonImmutable $createdAt,
        public array $payload,
    ) {}
}
