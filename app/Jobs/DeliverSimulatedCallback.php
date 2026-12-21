<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AuditCategory;
use App\Enums\OperationalEvent;
use App\Infrastructure\Payments\HmacWebhookVerifier;
use App\Logging\OperationalLogger;
use App\Models\PaymentAttempt;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Throwable;

final class DeliverSimulatedCallback implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 15;

    public function __construct(
        public readonly string $eventId,
        public readonly string $eventType,
        public readonly string $createdAtIso,
        public readonly string $gatewayReference,
        public readonly string $attemptUlid,
        public readonly string $bookingUlid,
        public readonly int $attemptId,
        public readonly int $cinemaId,
        public readonly int $amount,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 90];
    }

    public function handle(HttpFactory $http): void
    {
        $secret = config('richie_cinema.payment.webhook_secret');

        if (! is_string($secret) || trim($secret) === '') {
            throw new RuntimeException('Payment webhook secret is not configured.');
        }

        $configuredUrl = config('richie_cinema.payment.webhook_url');
        $webhookUrl = is_string($configuredUrl) && trim($configuredUrl) !== ''
            ? trim($configuredUrl)
            : (Route::has('webhooks.payments.simulated')
                ? route('webhooks.payments.simulated')
                : url('/webhooks/payments/simulated'));

        $rawBody = json_encode([
            'event_id' => $this->eventId,
            'type' => $this->eventType,
            'created_at' => $this->createdAtIso,
            'data' => [
                'reference' => $this->gatewayReference,
                'attempt_ulid' => $this->attemptUlid,
                'amount' => $this->amount,
                'currency' => 'IDR',
            ],
        ], JSON_THROW_ON_ERROR);

        $timestamp = CarbonImmutable::now('UTC')->getTimestamp();
        $signature = HmacWebhookVerifier::sign($rawBody, $timestamp, $secret);

        $response = $http
            ->timeout(5)
            ->withHeaders([
                HmacWebhookVerifier::TIMESTAMP_HEADER => (string) $timestamp,
                HmacWebhookVerifier::SIGNATURE_HEADER => $signature,
                'Accept' => 'application/json',
            ])
            ->withBody($rawBody, 'application/json')
            ->post($webhookUrl);

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Simulated payment callback delivery failed with HTTP %d.',
                $response->status(),
            ));
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(OperationalLogger::class)->record(OperationalEvent::PaymentCallbackDeliveryFailed, [
            'booking_ulid' => $this->bookingUlid,
            'attempt_ulid' => $this->attemptUlid,
            'event_id' => $this->eventId,
            'event_type' => $this->eventType,
            'error' => $exception?->getMessage(),
        ]);

        app(AuditLogger::class)->log(
            category: AuditCategory::Payment,
            event: 'payment.callback_delivery_failed',
            subjectType: PaymentAttempt::class,
            subjectId: $this->attemptId,
            cinemaId: $this->cinemaId,
            metadata: [
                'booking_ulid' => $this->bookingUlid,
                'attempt_ulid' => $this->attemptUlid,
                'event_id' => $this->eventId,
                'event_type' => $this->eventType,
            ],
        );
    }
}
