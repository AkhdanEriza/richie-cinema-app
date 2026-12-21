<?php

declare(strict_types=1);

namespace App\Actions\Payment;

use App\Models\PaymentAttempt;

final readonly class StartPaymentResult
{
    public function __construct(
        public PaymentAttempt $attempt,
        public string $redirectUrl,
        public bool $reusedExisting,
    ) {}
}
