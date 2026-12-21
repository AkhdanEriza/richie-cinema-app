<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Payments\ChargeRequest;
use App\Payments\ChargeResult;

interface PaymentGateway
{
    public function createCharge(ChargeRequest $request): ChargeResult;

    public function redirectUrlFor(string $attemptUlid, string $gatewayReference): string;
}
