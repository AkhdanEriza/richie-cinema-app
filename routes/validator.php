<?php

declare(strict_types=1);

use App\Http\Controllers\Validator\DashboardController;
use App\Http\Controllers\Validator\HistoryController;
use App\Http\Controllers\Validator\ValidationController;
use Illuminate\Support\Facades\Route;

Route::prefix('validator')
    ->name('validator.')
    ->middleware(['auth', 'account.not-locked', 'session.policy', 'role:validator', 'no-store'])
    ->group(function (): void {
        Route::get('/', DashboardController::class)
            ->middleware('throttle:global')
            ->name('dashboard');

        Route::post('/validations', [ValidationController::class, 'store'])
            ->middleware('throttle:validate-ticket')
            ->name('validations.store');

        Route::get('/history', HistoryController::class)
            ->middleware('throttle:global')
            ->name('history');
    });
