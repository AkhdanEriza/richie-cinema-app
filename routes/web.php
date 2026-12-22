<?php

declare(strict_types=1);

use App\Http\Controllers\Catalog\CinemaController;
use App\Http\Controllers\Catalog\FilmController;
use App\Http\Controllers\Catalog\HomeController;
use App\Http\Controllers\Catalog\ShowtimeController;
use App\Http\Controllers\Customer\BookingController;
use App\Http\Controllers\Customer\PaymentController;
use App\Http\Controllers\Customer\SimulatedGatewayController;
use App\Http\Controllers\Customer\TicketController;
use App\Http\Controllers\Customer\TicketQrController;
use App\Http\Controllers\System\CspReportController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)
    ->middleware('throttle:global')
    ->name('home');

Route::get('/films', [FilmController::class, 'index'])
    ->middleware('throttle:search')
    ->name('films.index');

Route::get('/films/{film:slug}', [FilmController::class, 'show'])
    ->middleware('throttle:global')
    ->name('films.show');

Route::get('/cinemas', [CinemaController::class, 'index'])
    ->middleware('throttle:global')
    ->name('cinemas.index');

Route::get('/cinemas/{cinema:slug}', [CinemaController::class, 'show'])
    ->middleware('throttle:global')
    ->name('cinemas.show');

Route::get('/showtimes/{showtime:ulid}', [ShowtimeController::class, 'show'])
    ->middleware('throttle:seat-polling')
    ->name('showtimes.show');

Route::middleware(['auth', 'account.not-locked', 'session.policy'])->group(function (): void {
    Route::get('/bookings', [BookingController::class, 'index'])
        ->middleware(['no-store', 'throttle:global'])
        ->name('bookings.index');

    Route::post('/showtimes/{showtime:ulid}/bookings', [BookingController::class, 'store'])
        ->middleware(['verified', 'throttle:hold-seats'])
        ->name('bookings.store');

    Route::get('/bookings/{booking:ulid}', [BookingController::class, 'show'])
        ->middleware(['no-store', 'throttle:global'])
        ->name('bookings.show');

    Route::post('/bookings/{booking:ulid}/cancel', [BookingController::class, 'cancel'])
        ->middleware(['verified', 'throttle:global'])
        ->name('bookings.cancel');

    Route::post('/bookings/{booking:ulid}/payments', [PaymentController::class, 'store'])
        ->middleware(['verified', 'simulation.enabled', 'throttle:payment'])
        ->name('bookings.payments.store');

    Route::get('/bookings/{booking:ulid}/payments/{payment:ulid}', [PaymentController::class, 'show'])
        ->middleware(['no-store', 'throttle:payment-status'])
        ->name('bookings.payments.show');

    Route::get('/simulated-gateway/{payment:ulid}', [SimulatedGatewayController::class, 'show'])
        ->middleware(['simulation.enabled', 'no-store', 'throttle:payment'])
        ->name('gateway.simulated.show');

    Route::post('/simulated-gateway/{payment:ulid}', [SimulatedGatewayController::class, 'store'])
        ->middleware(['verified', 'simulation.enabled', 'throttle:payment'])
        ->name('gateway.simulated.store');

    Route::get('/tickets/{ticket:ulid}', [TicketController::class, 'show'])
        ->middleware(['no-store', 'throttle:global'])
        ->name('tickets.show');

    Route::get('/tickets/{ticket:ulid}/qr.svg', TicketQrController::class)
        ->middleware(['no-store', 'throttle:global'])
        ->name('tickets.qr');
});

Route::middleware(['auth', 'account.not-locked', 'session.policy', 'verified', 'two-factor.required', 'no-store', 'throttle:global'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

Route::post('/csp-report', CspReportController::class)
    ->middleware('throttle:csp-report')
    ->name('csp.report');

require __DIR__.'/auth.php';
require __DIR__.'/settings.php';
require __DIR__.'/validator.php';
require __DIR__.'/admin.php';
