<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentWebhookOutcome: string
{
    case Processed = 'processed';
    case RejectedAmountMismatch = 'rejected_amount_mismatch';
    case IgnoredState = 'ignored_state';
    case LateAfterExpiry = 'late_after_expiry';
}
