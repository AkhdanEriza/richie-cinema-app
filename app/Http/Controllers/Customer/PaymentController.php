<?php

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Actions\Payment\StartPaymentAttempt;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StartPaymentRequest;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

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
}
