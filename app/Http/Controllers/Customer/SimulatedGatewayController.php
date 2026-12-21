<?php

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Actions\Payment\DispatchSimulatedCallback;
use App\Actions\Payment\GetSimulatedGatewayPayment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\SimulatePaymentOutcomeRequest;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class SimulatedGatewayController extends Controller
{
    public function show(
        Request $request,
        string $payment,
        GetSimulatedGatewayPayment $getSimulatedGatewayPayment,
    ): Response {
        $user = $request->user();
        assert($user instanceof User);

        $paymentAttempt = PaymentAttempt::query()
            ->ownedBy($user)
            ->where('ulid', $payment)
            ->with(['booking'])
            ->firstOrFail();

        Gate::authorize('view', $paymentAttempt);

        return Inertia::render(
            'customer/gateway/simulated',
            $getSimulatedGatewayPayment->handle($paymentAttempt),
        );
    }

    public function store(
        SimulatePaymentOutcomeRequest $request,
        string $payment,
        DispatchSimulatedCallback $dispatchSimulatedCallback,
    ): RedirectResponse {
        $user = $request->user();
        assert($user instanceof User);

        $paymentAttempt = PaymentAttempt::query()
            ->ownedBy($user)
            ->where('ulid', $payment)
            ->with(['booking'])
            ->firstOrFail();

        $booking = $paymentAttempt->booking;
        assert($booking instanceof Booking);

        Gate::authorize('create', [PaymentAttempt::class, $booking]);

        /** @var array{outcome: string} $validated */
        $validated = $request->validated();

        $dispatched = $dispatchSimulatedCallback->handle($paymentAttempt, $validated['outcome']);

        if (! $dispatched) {
            return to_route('bookings.show', ['booking' => $booking->ulid], 303)
                ->with('flash.error', __('messages.payment.attempt_not_active'));
        }

        return to_route('bookings.payments.show', [
            'booking' => $booking->ulid,
            'payment' => $paymentAttempt->ulid,
        ], 303);
    }
}
