<?php

declare(strict_types=1);

namespace App\Actions\Payment;

use App\Actions\Booking\ExpireBookings;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\BookingExpired;
use App\Exceptions\BookingNotPayable;
use App\Exceptions\SimulationDisabled;
use App\Jobs\DeliverSimulatedCallback;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class DispatchSimulatedCallback
{
    public function __construct(
        private readonly ExpireBookings $expireBookings,
    ) {}

    public function handle(PaymentAttempt $paymentAttempt, string $outcome): bool
    {
        if (config('richie_cinema.payment.simulation') !== true) {
            throw SimulationDisabled::create();
        }

        $eventType = match ($outcome) {
            'succeeded' => 'payment.succeeded',
            'failed' => 'payment.failed',
            'expired' => 'payment.expired',
            default => throw new InvalidArgumentException(sprintf('Unsupported simulation outcome [%s].', $outcome)),
        };

        $nowUtc = CarbonImmutable::now('UTC');
        $booking = $paymentAttempt->booking;
        assert($booking instanceof Booking);

        if ($booking->status === BookingStatus::PendingPayment && $booking->expires_at->lte($nowUtc)) {
            $this->expireBookings->expireBooking($booking->id, $nowUtc);
            $booking->refresh();
            $paymentAttempt->refresh();
        } elseif ($paymentAttempt->status === PaymentStatus::Initiated && $paymentAttempt->expires_at->lte($nowUtc)) {
            $this->expireBookings->expireAttempt($paymentAttempt->id, $nowUtc);
            $paymentAttempt->refresh();
        }

        if ($booking->status === BookingStatus::Expired) {
            throw BookingExpired::create($booking->ulid);
        }

        if ($booking->status !== BookingStatus::PendingPayment) {
            throw BookingNotPayable::create($booking->ulid);
        }

        if ($paymentAttempt->status !== PaymentStatus::Initiated || $paymentAttempt->gateway_reference === null) {
            return false;
        }

        // Fixed once on click so queue retries send the exact same event_id (OD-38).
        $eventId = 'evt_'.strtolower((string) Str::ulid());

        DeliverSimulatedCallback::dispatch(
            eventId: $eventId,
            eventType: $eventType,
            createdAtIso: $nowUtc->toIso8601String(),
            gatewayReference: $paymentAttempt->gateway_reference,
            attemptUlid: $paymentAttempt->ulid,
            bookingUlid: $booking->ulid,
            attemptId: $paymentAttempt->id,
            cinemaId: $booking->cinema_id,
            amount: $paymentAttempt->amount,
        );

        return true;
    }
}
