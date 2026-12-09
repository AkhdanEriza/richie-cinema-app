<?php

declare(strict_types=1);

use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\TwoFactorController;
use App\Http\Middleware\RequirePasswordConfirmationOnEmailChange;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'account.not-locked', 'session.policy', 'no-store'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])
        ->name('settings.profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])
        ->middleware(RequirePasswordConfirmationOnEmailChange::class)
        ->name('settings.profile.update');

    Route::get('settings/password', [PasswordController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('settings.password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])
        ->middleware([RequirePassword::class, 'throttle:6,1'])
        ->name('settings.password.update');

    Route::get('settings/two-factor', [TwoFactorController::class, 'show'])
        ->name('settings.two-factor.show');

    Route::inertia('settings/appearance', 'settings/Appearance')
        ->name('appearance.edit');
});
