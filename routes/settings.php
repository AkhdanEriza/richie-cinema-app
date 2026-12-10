<?php

declare(strict_types=1);

use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\TwoFactorController;
use App\Http\Middleware\RequirePasswordConfirmationOnEmailChange;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'account.not-locked', 'session.policy', 'no-store'])->group(function () {
    Route::get('settings/profile', [ProfileController::class, 'edit'])
        ->middleware('throttle:global')
        ->name('settings.profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])
        ->middleware([RequirePasswordConfirmationOnEmailChange::class, 'throttle:global'])
        ->name('settings.profile.update');

    Route::get('settings/password', [PasswordController::class, 'edit'])
        ->middleware(['password.confirm', 'throttle:global'])
        ->name('settings.password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])
        ->middleware(['password.confirm', 'throttle:6,1'])
        ->name('settings.password.update');

    Route::get('settings/two-factor', [TwoFactorController::class, 'show'])
        ->middleware('throttle:global')
        ->name('settings.two-factor.show');
});
