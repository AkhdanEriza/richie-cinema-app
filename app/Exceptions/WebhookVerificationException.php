<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\OperationalEvent;
use RuntimeException;

final class WebhookVerificationException extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly string $errorCode,
        public readonly string $reason,
        public readonly ?OperationalEvent $operationalEvent,
    ) {
        parent::__construct($message);
    }

    public static function payloadTooLarge(): self
    {
        return new self(
            message: 'Webhook payload exceeds maximum allowed size.',
            statusCode: 413,
            errorCode: 'payload_too_large',
            reason: 'body_too_large',
            operationalEvent: null,
        );
    }

    public static function staleTimestamp(string $reason = 'timestamp_out_of_window'): self
    {
        return new self(
            message: 'Webhook timestamp is outside the accepted window.',
            statusCode: 400,
            errorCode: 'stale_timestamp',
            reason: $reason,
            operationalEvent: OperationalEvent::SecurityWebhookStale,
        );
    }

    public static function invalidSignature(string $reason = 'signature_mismatch'): self
    {
        return new self(
            message: 'Webhook signature verification failed.',
            statusCode: 401,
            errorCode: 'invalid_signature',
            reason: $reason,
            operationalEvent: OperationalEvent::SecurityWebhookSignatureInvalid,
        );
    }

    public static function invalidPayload(string $reason = 'invalid_schema'): self
    {
        return new self(
            message: 'Webhook payload is invalid.',
            statusCode: 400,
            errorCode: 'invalid_payload',
            reason: $reason,
            operationalEvent: null,
        );
    }
}
