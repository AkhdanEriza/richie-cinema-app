<?php

declare(strict_types=1);

namespace App\Payments;

use App\Enums\PaymentMethod;
use Carbon\CarbonImmutable;

final readonly class ChargeRequest
{
    public function __construct(
        public string $attemptUlid,
        public string $bookingUlid,
        public string $bookingCode,
        public PaymentMethod $method,
        public int $amount,
        public CarbonImmutable $expiresAt,
    ) {}
}
