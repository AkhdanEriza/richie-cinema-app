<?php

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Actions\Payment\GetPaymentStatus;
use App\Actions\Payment\StartPaymentAttempt;
use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StartPaymentRequest;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class PaymentController extends Controller
{
    public function store(
        StartPaymentRequest $request,
        string $booking,
        StartPaymentAttempt $startPaymentAttempt,
    ): RedirectResponse {
        $user = $request->user();
        assert($user instanceof User);

        $bookingModel = Booking::query()
            ->ownedBy($user)
            ->where('ulid', $booking)
            ->firstOrFail();

        Gate::authorize('create', [PaymentAttempt::class, $bookingModel]);

        /** @var array{method: string, idempotency_key: string} $validated */
        $validated = $request->validated();

        $result = $startPaymentAttempt->handle(
            user: $user,
            bookingUlid: $bookingModel->ulid,
            method: PaymentMethod::from($validated['method']),
            idempotencyKey: $validated['idempotency_key'],
            request: $request,
        );

        if ($result->attempt->status !== PaymentStatus::Initiated) {
            return to_route('bookings.show', ['booking' => $bookingModel->ulid], 303)
                ->with('flash.error', __('messages.payment.attempt_not_active'));
        }

        return redirect()->to($result->redirectUrl, 303);
    }

    public function show(
        Request $request,
        string $booking,
        string $payment,
        GetPaymentStatus $getPaymentStatus,
    ): Response|RedirectResponse {
        $user = $request->user();
        assert($user instanceof User);

        $bookingModel = Booking::query()
            ->ownedBy($user)
            ->where('ulid', $booking)
            ->firstOrFail();

        $paymentAttempt = PaymentAttempt::query()
            ->where('booking_id', $bookingModel->id)
            ->where('ulid', $payment)
            ->firstOrFail();

        $paymentAttempt->setRelation('booking', $bookingModel);
        Gate::authorize('view', $paymentAttempt);

        $payload = $getPaymentStatus->handle($bookingModel, $paymentAttempt);

        return match ($paymentAttempt->status) {
            PaymentStatus::Succeeded => to_route('bookings.show', ['booking' => $bookingModel->ulid], 303)
                ->with('flash.success', __('messages.payment.succeeded')),
            PaymentStatus::Failed => to_route('bookings.show', ['booking' => $bookingModel->ulid], 303)
                ->with('flash.error', __('messages.payment.failed')),
            PaymentStatus::Expired => to_route('bookings.show', ['booking' => $bookingModel->ulid], 303)
                ->with(
                    'flash.error',
                    $bookingModel->status === BookingStatus::Expired
                        ? __('messages.booking.expired')
                        : __('messages.payment.attempt_expired'),
                ),
            PaymentStatus::Initiated => Inertia::render('customer/bookings/payment-status', $payload),
        };
    }
}
