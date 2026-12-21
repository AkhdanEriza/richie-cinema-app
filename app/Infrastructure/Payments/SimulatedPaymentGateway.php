<?php

declare(strict_types=1);

namespace App\Infrastructure\Payments;

use App\Contracts\PaymentGateway;
use App\Exceptions\SimulationDisabled;
use App\Payments\ChargeRequest;
use App\Payments\ChargeResult;
use Illuminate\Support\Facades\Route;

final class SimulatedPaymentGateway implements PaymentGateway
{
    public function createCharge(ChargeRequest $request): ChargeResult
    {
        $this->ensureSimulationEnabled();

        return new ChargeResult(
            reference: 'SIM-'.strtoupper($request->attemptUlid),
            redirectUrl: $this->buildRedirectUrl($request->attemptUlid),
            expiresAt: $request->expiresAt,
        );
    }

    public function redirectUrlFor(string $attemptUlid, string $gatewayReference): string
    {
        $this->ensureSimulationEnabled();

        return $this->buildRedirectUrl($attemptUlid);
    }

    private function ensureSimulationEnabled(): void
    {
        if (config('richie_cinema.payment.simulation') !== true) {
            throw SimulationDisabled::create();
        }
    }

    private function buildRedirectUrl(string $attemptUlid): string
    {
        return Route::has('gateway.simulated.show')
            ? route('gateway.simulated.show', ['payment' => $attemptUlid])
            : url('/simulated-gateway/'.$attemptUlid);
    }
}
