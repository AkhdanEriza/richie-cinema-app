<?php

declare(strict_types=1);

namespace App\Infrastructure\Payments;

use App\Contracts\WebhookVerifier;
use App\Exceptions\WebhookVerificationException;
use App\Payments\VerifiedEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use JsonException;
use Throwable;

final class HmacWebhookVerifier implements WebhookVerifier
{
    public const string TIMESTAMP_HEADER = 'X-RichieCinema-Timestamp';

    public const string SIGNATURE_HEADER = 'X-RichieCinema-Signature';

    /**
     * @var list<string>
     */
    public const array ALLOWED_EVENT_TYPES = [
        'payment.succeeded',
        'payment.failed',
        'payment.expired',
    ];

    public static function sign(string $rawBody, int $timestamp, string $secret): string
    {
        return 'v1='.hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);
    }

    /**
     * @param  array<string, list<string>|string|null>  $headers
     */
    public function verify(string $rawBody, array $headers): VerifiedEvent
    {
        $maxBodyBytes = (int) config('richie_cinema.webhook_max_body_bytes', 8192);

        if (strlen($rawBody) > $maxBodyBytes) {
            throw WebhookVerificationException::payloadTooLarge();
        }

        $normalizedHeaders = $this->normalizeHeaders($headers);

        $timestamp = $this->validateTimestamp($normalizedHeaders['x-richiecinema-timestamp'] ?? null);
        $this->validateSignature($rawBody, $timestamp, $normalizedHeaders['x-richiecinema-signature'] ?? null);

        return $this->decodeAndValidatePayload($rawBody);
    }

    /**
     * @param  array<string, list<string>|string|null>  $headers
     * @return array<string, string>
     */
    private function normalizeHeaders(array $headers): array
    {
        $normalized = [];

        foreach ($headers as $name => $value) {
            $lowerName = strtolower($name);

            if (is_array($value)) {
                $first = $value[0] ?? null;
                if (is_string($first)) {
                    $normalized[$lowerName] = trim($first);
                }

                continue;
            }

            if (is_string($value)) {
                $normalized[$lowerName] = trim($value);
            }
        }

        return $normalized;
    }

    private function validateTimestamp(?string $timestampRaw): int
    {
        if ($timestampRaw === null || $timestampRaw === '' || preg_match('/^\d{1,12}$/', $timestampRaw) !== 1) {
            throw WebhookVerificationException::invalidPayload('missing_or_invalid_timestamp');
        }

        $timestamp = (int) $timestampRaw;
        $maxAgeSeconds = (int) config('richie_cinema.webhook_max_age_seconds', 300);
        $nowTimestamp = CarbonImmutable::now('UTC')->getTimestamp();

        if (abs($nowTimestamp - $timestamp) > $maxAgeSeconds) {
            throw WebhookVerificationException::staleTimestamp();
        }

        return $timestamp;
    }

    private function validateSignature(string $rawBody, int $timestamp, ?string $signature): void
    {
        if ($signature === null || $signature === '' || preg_match('/^v1=[a-f0-9]{64}$/', $signature) !== 1) {
            throw WebhookVerificationException::invalidSignature('missing_or_malformed_signature');
        }

        $secrets = $this->configuredSecrets();

        if ($secrets === []) {
            throw WebhookVerificationException::invalidSignature('webhook_secret_missing');
        }

        // Check every active secret without short-circuiting so rotation overlap (OD-63) stays constant-time.
        $matched = false;

        foreach ($secrets as $secret) {
            $expected = self::sign($rawBody, $timestamp, $secret);
            if (hash_equals($expected, $signature)) {
                $matched = true;
            }
        }

        if (! $matched) {
            throw WebhookVerificationException::invalidSignature();
        }
    }

    /**
     * @return list<string>
     */
    private function configuredSecrets(): array
    {
        $candidates = [
            config('richie_cinema.payment.webhook_secret'),
            config('richie_cinema.payment.webhook_secret_previous'),
        ];

        $secrets = [];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                $secrets[] = $candidate;
            }
        }

        return $secrets;
    }

    private function decodeAndValidatePayload(string $rawBody): VerifiedEvent
    {
        try {
            $decoded = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw WebhookVerificationException::invalidPayload('malformed_json');
        }

        if (! is_array($decoded)) {
            throw WebhookVerificationException::invalidPayload('invalid_root_type');
        }

        $eventId = $decoded['event_id'] ?? null;
        $type = $decoded['type'] ?? null;
        $createdAtRaw = $decoded['created_at'] ?? null;
        $data = $decoded['data'] ?? null;

        if (! is_string($eventId) || preg_match('/^[A-Za-z0-9._-]{8,64}$/', $eventId) !== 1) {
            throw WebhookVerificationException::invalidPayload('invalid_event_id');
        }

        if (! is_string($type) || ! in_array($type, self::ALLOWED_EVENT_TYPES, true)) {
            throw WebhookVerificationException::invalidPayload('invalid_event_type');
        }

        if (! is_string($createdAtRaw) || trim($createdAtRaw) === '') {
            throw WebhookVerificationException::invalidPayload('invalid_created_at');
        }

        try {
            $createdAt = CarbonImmutable::parse($createdAtRaw)->utc();
        } catch (Throwable) {
            throw WebhookVerificationException::invalidPayload('invalid_created_at');
        }

        if (! is_array($data)) {
            throw WebhookVerificationException::invalidPayload('invalid_data');
        }

        $reference = $data['reference'] ?? null;
        $attemptUlid = $data['attempt_ulid'] ?? null;
        $amount = $data['amount'] ?? null;
        $currency = $data['currency'] ?? null;

        if (! is_string($reference) || preg_match('/^[A-Za-z0-9_-]{6,64}$/', $reference) !== 1) {
            throw WebhookVerificationException::invalidPayload('invalid_reference');
        }

        if (! is_string($attemptUlid) || ! Str::isUlid($attemptUlid)) {
            throw WebhookVerificationException::invalidPayload('invalid_attempt_ulid');
        }

        if (! is_int($amount) || $amount <= 0) {
            throw WebhookVerificationException::invalidPayload('invalid_amount');
        }

        if ($currency !== 'IDR') {
            throw WebhookVerificationException::invalidPayload('invalid_currency');
        }

        $normalizedAttemptUlid = strtolower($attemptUlid);
        $canonicalPayload = [
            'event_id' => $eventId,
            'type' => $type,
            'created_at' => $createdAt->toIso8601String(),
            'data' => [
                'reference' => $reference,
                'attempt_ulid' => $normalizedAttemptUlid,
                'amount' => $amount,
                'currency' => 'IDR',
            ],
        ];

        return new VerifiedEvent(
            eventId: $eventId,
            type: $type,
            reference: $reference,
            attemptUlid: $normalizedAttemptUlid,
            amount: $amount,
            currency: 'IDR',
            createdAt: $createdAt,
            payload: $canonicalPayload,
        );
    }
}
