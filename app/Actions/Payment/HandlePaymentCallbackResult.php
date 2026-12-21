<?php

declare(strict_types=1);

namespace App\Actions\Payment;

use App\Enums\PaymentWebhookOutcome;

final readonly class HandlePaymentCallbackResult
{
    public function __construct(
        public string $status,
        public ?PaymentWebhookOutcome $outcome = null,
        public ?string $bookingUlid = null,
        public ?string $attemptUlid = null,
    ) {}
}
