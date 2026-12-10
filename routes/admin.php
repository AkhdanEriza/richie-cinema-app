<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\StaffTwoFactorController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->middleware(['auth', 'account.not-locked', 'session.policy', 'role:cinema_admin,super_admin', 'two-factor.required', 'no-store'])
    ->group(function (): void {
        Route::middleware(['role:super_admin'])->group(function (): void {
            Route::post('staff/{user}/reset-two-factor', StaffTwoFactorController::class)
                ->middleware(['password.confirm', 'throttle:admin-write'])
                ->name('admin.staff.reset-2fa');
        });
    });
