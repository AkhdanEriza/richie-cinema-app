<?php

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Actions\Payment\GetSimulatedGatewayPayment;
use App\Http\Controllers\Controller;
use App\Models\PaymentAttempt;
use App\Models\User;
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
}
