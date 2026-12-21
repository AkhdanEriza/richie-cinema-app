<?php

declare(strict_types=1);

use App\Http\Controllers\Webhook\SimulatedPaymentController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/payments/simulated', SimulatedPaymentController::class)
    ->middleware(['throttle:webhook'])
    ->name('webhooks.payments.simulated');
