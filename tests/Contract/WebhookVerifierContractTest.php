<?php

declare(strict_types=1);

use App\Contracts\WebhookVerifier;
use App\Enums\OperationalEvent;
use App\Exceptions\WebhookVerificationException;
use App\Infrastructure\Payments\HmacWebhookVerifier;
use App\Payments\VerifiedEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * @return array<string, array{0: callable(): WebhookVerifier}>
 */
dataset('webhook_verifiers', [
    'hmac' => [
        static fn (): WebhookVerifier => app(HmacWebhookVerifier::class),
    ],
]);

/**
 * @param  array<string, mixed>  $overrides
 * @return array{body: string, attempt_ulid: string, event_id: string}
 */
function makeWebhookPayload(string $type = 'payment.succeeded', array $overrides = []): array
{
    $attemptUlid = strtolower((string) Str::ulid());
    $eventId = 'evt_'.strtolower((string) Str::ulid());
    $payload = array_replace_recursive([
        'event_id' => $eventId,
        'type' => $type,
        'created_at' => '2026-12-21T09:00:00Z',
        'data' => [
            'reference' => 'SIM-'.strtoupper($attemptUlid),
            'attempt_ulid' => $attemptUlid,
            'amount' => 90000,
            'currency' => 'IDR',
        ],
    ], $overrides);

    return [
        'body' => json_encode($payload, JSON_THROW_ON_ERROR),
        'attempt_ulid' => $attemptUlid,
        'event_id' => $eventId,
    ];
}

beforeEach(function (): void {
    config([
        'richie_cinema.payment.webhook_secret' => str_repeat('ab', 32),
        'richie_cinema.payment.webhook_secret_previous' => null,
        'richie_cinema.webhook_max_age_seconds' => 300,
        'richie_cinema.webhook_max_body_bytes' => 8192,
    ]);
});

it('verifies valid signed callbacks for all supported event types with case-insensitive headers', function (callable $factory, string $eventType): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);

    /** @var WebhookVerifier $verifier */
    $verifier = $factory();
    $sample = makeWebhookPayload($eventType, ['extra_untrusted_field' => 'dropped']);
    $timestamp = $nowUtc->getTimestamp();
    $secret = (string) config('richie_cinema.payment.webhook_secret');
    $signature = HmacWebhookVerifier::sign($sample['body'], $timestamp, $secret);

    $verified = $verifier->verify($sample['body'], [
        'x-richiecinema-timestamp' => [(string) $timestamp],
        'X-RICHIEcinema-Signature' => $signature,
    ]);

    expect($verified)->toBeInstanceOf(VerifiedEvent::class)
        ->and($verified->eventId)->toBe($sample['event_id'])
        ->and($verified->type)->toBe($eventType)
        ->and($verified->attemptUlid)->toBe($sample['attempt_ulid'])
        ->and($verified->reference)->toBe('SIM-'.strtoupper($sample['attempt_ulid']))
        ->and($verified->amount)->toBe(90000)
        ->and($verified->currency)->toBe('IDR')
        ->and($verified->payload)->not->toHaveKey('extra_untrusted_field');
})->with('webhook_verifiers')->with(['payment.succeeded', 'payment.failed', 'payment.expired'])->group('T-PY-28');

it('rejects oversized webhook bodies with 413 before inspecting headers', function (callable $factory): void {
    /** @var WebhookVerifier $verifier */
    $verifier = $factory();
    $oversizedBody = str_repeat('x', 8193);

    try {
        $verifier->verify($oversizedBody, []);
        $this->fail('Expected WebhookVerificationException was not thrown.');
    } catch (WebhookVerificationException $exception) {
        expect($exception->statusCode)->toBe(413)
            ->and($exception->errorCode)->toBe('payload_too_large');
    }
})->with('webhook_verifiers')->group('T-PY-28', 'T-PY-15');

it('rejects stale timestamps older or newer than 300 seconds with 400 and security event', function (callable $factory, int $offsetSeconds): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);

    /** @var WebhookVerifier $verifier */
    $verifier = $factory();
    $sample = makeWebhookPayload();
    $timestamp = $nowUtc->getTimestamp() + $offsetSeconds;
    $signature = HmacWebhookVerifier::sign($sample['body'], $timestamp, (string) config('richie_cinema.payment.webhook_secret'));

    try {
        $verifier->verify($sample['body'], [
            HmacWebhookVerifier::TIMESTAMP_HEADER => (string) $timestamp,
            HmacWebhookVerifier::SIGNATURE_HEADER => $signature,
        ]);
        $this->fail('Expected WebhookVerificationException was not thrown.');
    } catch (WebhookVerificationException $exception) {
        expect($exception->statusCode)->toBe(400)
            ->and($exception->operationalEvent)->toBe(OperationalEvent::SecurityWebhookStale);
    }
})->with('webhook_verifiers')->with([-301, 301])->group('T-PY-28', 'T-PY-14');

it('rejects invalid or missing signatures with 401 and security event', function (callable $factory, ?string $badSignature): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);

    /** @var WebhookVerifier $verifier */
    $verifier = $factory();
    $sample = makeWebhookPayload();

    try {
        $verifier->verify($sample['body'], [
            HmacWebhookVerifier::TIMESTAMP_HEADER => (string) $nowUtc->getTimestamp(),
            HmacWebhookVerifier::SIGNATURE_HEADER => $badSignature,
        ]);
        $this->fail('Expected WebhookVerificationException was not thrown.');
    } catch (WebhookVerificationException $exception) {
        expect($exception->statusCode)->toBe(401)
            ->and($exception->operationalEvent)->toBe(OperationalEvent::SecurityWebhookSignatureInvalid);
    }
})->with('webhook_verifiers')->with([
    'null' => [null],
    'missing v1 prefix' => [str_repeat('a', 64)],
    'wrong hmac' => ['v1='.str_repeat('0', 64)],
])->group('T-PY-28', 'T-PY-13');

it('rejects malformed json and invalid schema fields with 400', function (callable $factory, string $body): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);

    /** @var WebhookVerifier $verifier */
    $verifier = $factory();
    $timestamp = $nowUtc->getTimestamp();
    $signature = HmacWebhookVerifier::sign($body, $timestamp, (string) config('richie_cinema.payment.webhook_secret'));

    try {
        $verifier->verify($body, [
            HmacWebhookVerifier::TIMESTAMP_HEADER => (string) $timestamp,
            HmacWebhookVerifier::SIGNATURE_HEADER => $signature,
        ]);
        $this->fail('Expected WebhookVerificationException was not thrown.');
    } catch (WebhookVerificationException $exception) {
        expect($exception->statusCode)->toBe(400)
            ->and($exception->errorCode)->toBe('invalid_payload');
    }
})->with('webhook_verifiers')->with([
    'malformed json' => ['{not-json'],
    'unknown type' => [makeWebhookPayload('payment.refunded')['body']],
    'float amount' => [makeWebhookPayload('payment.succeeded', ['data' => ['amount' => 90000.5]])['body']],
    'non-IDR currency' => [makeWebhookPayload('payment.succeeded', ['data' => ['currency' => 'USD']])['body']],
    'short event_id' => [makeWebhookPayload('payment.succeeded', ['event_id' => 'short'])['body']],
    'invalid attempt_ulid' => [makeWebhookPayload('payment.succeeded', ['data' => ['attempt_ulid' => 'not-a-ulid']])['body']],
])->group('T-PY-28');

it('accepts both current and previous secrets during webhook rotation and rejects previous after removal', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC');
    $this->travelTo($nowUtc);

    $oldSecret = str_repeat('11', 32);
    $newSecret = str_repeat('22', 32);
    $sample = makeWebhookPayload();
    $timestamp = $nowUtc->getTimestamp();

    config([
        'richie_cinema.payment.webhook_secret' => $newSecret,
        'richie_cinema.payment.webhook_secret_previous' => $oldSecret,
    ]);

    $verifier = app(WebhookVerifier::class);
    $oldSig = HmacWebhookVerifier::sign($sample['body'], $timestamp, $oldSecret);
    $newSig = HmacWebhookVerifier::sign($sample['body'], $timestamp, $newSecret);

    expect($verifier->verify($sample['body'], [
        HmacWebhookVerifier::TIMESTAMP_HEADER => (string) $timestamp,
        HmacWebhookVerifier::SIGNATURE_HEADER => $oldSig,
    ]))->toBeInstanceOf(VerifiedEvent::class);

    expect($verifier->verify($sample['body'], [
        HmacWebhookVerifier::TIMESTAMP_HEADER => (string) $timestamp,
        HmacWebhookVerifier::SIGNATURE_HEADER => $newSig,
    ]))->toBeInstanceOf(VerifiedEvent::class);

    config(['richie_cinema.payment.webhook_secret_previous' => null]);

    expect(fn (): VerifiedEvent => $verifier->verify($sample['body'], [
        HmacWebhookVerifier::TIMESTAMP_HEADER => (string) $timestamp,
        HmacWebhookVerifier::SIGNATURE_HEADER => $oldSig,
    ]))->toThrow(WebhookVerificationException::class);
})->group('T-PY-28', 'T-CF-11');

it('resolves WebhookVerifier from the service container', function (): void {
    expect(app(WebhookVerifier::class))->toBeInstanceOf(HmacWebhookVerifier::class);
})->group('T-PY-28');
