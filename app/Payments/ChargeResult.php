<?php

declare(strict_types=1);

namespace App\Payments;

use Carbon\CarbonImmutable;

final readonly class ChargeResult
{
    public function __construct(
        public string $reference,
        public string $redirectUrl,
        public CarbonImmutable $expiresAt,
    ) {}
}
