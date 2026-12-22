<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BookingController;
use App\Http\Controllers\Admin\CinemaController;
use App\Http\Controllers\Admin\ConfigController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CustomerLockController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FilmController;
use App\Http\Controllers\Admin\PricingRuleController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReportExportController;
use App\Http\Controllers\Admin\ShowtimeController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\StaffInvitationController;
use App\Http\Controllers\Admin\StaffLockController;
use App\Http\Controllers\Admin\StaffTwoFactorController;
use App\Http\Controllers\Admin\StudioController;
use App\Http\Controllers\Admin\StudioLayoutController;
use App\Http\Middleware\RequirePasswordConfirmationOnStaffPrivilegeChange;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->middleware(['auth', 'account.not-locked', 'session.policy', 'role:cinema_admin,super_admin', 'two-factor.required', 'no-store'])
    ->group(function (): void {
        Route::get('/', DashboardController::class)
            ->middleware('throttle:global')
            ->name('admin.dashboard');

        Route::get('audit-logs', [AuditLogController::class, 'index'])
            ->middleware('throttle:global')
            ->name('admin.audit-logs.index');

        Route::get('bookings', [BookingController::class, 'index'])
            ->middleware('throttle:global')
            ->name('admin.bookings.index');

        Route::get('bookings/{booking}', [BookingController::class, 'show'])
            ->middleware('throttle:global')
            ->name('admin.bookings.show');

        Route::get('reports/sales', [ReportController::class, 'sales'])
            ->middleware('throttle:global')
            ->name('admin.reports.sales');

        Route::get('reports/sales/export', ReportExportController::class)
            ->middleware('throttle:export')
            ->name('admin.reports.sales.export');

        Route::get('films', [FilmController::class, 'index'])
            ->middleware('throttle:global')
            ->name('admin.films.index');

        Route::get('cinemas', [CinemaController::class, 'index'])
            ->middleware('throttle:global')
            ->name('admin.cinemas.index');

        Route::get('cinemas/{cinema}/edit', [CinemaController::class, 'edit'])
            ->middleware('throttle:global')
            ->name('admin.cinemas.edit');

        Route::put('cinemas/{cinema}', [CinemaController::class, 'update'])
            ->middleware('throttle:admin-write')
            ->name('admin.cinemas.update');

        Route::get('studios', [StudioController::class, 'index'])
            ->middleware('throttle:global')
            ->name('admin.studios.index');

        Route::get('studios/create', [StudioController::class, 'create'])
            ->middleware('throttle:global')
            ->name('admin.studios.create');

        Route::post('studios', [StudioController::class, 'store'])
            ->middleware('throttle:admin-write')
            ->name('admin.studios.store');

        Route::get('studios/{studio}/edit', [StudioController::class, 'edit'])
            ->middleware('throttle:global')
            ->name('admin.studios.edit');

        Route::put('studios/{studio}', [StudioController::class, 'update'])
            ->middleware('throttle:admin-write')
            ->name('admin.studios.update');

        Route::delete('studios/{studio}', [StudioController::class, 'destroy'])
            ->middleware(['password.confirm', 'throttle:admin-write'])
            ->name('admin.studios.destroy');

        Route::get('studios/{studio}/layout', [StudioLayoutController::class, 'edit'])
            ->middleware('throttle:global')
            ->name('admin.studios.layout.edit');

        Route::put('studios/{studio}/layout', [StudioLayoutController::class, 'update'])
            ->middleware('throttle:admin-write')
            ->name('admin.studios.layout.update');

        Route::get('pricing-rules', [PricingRuleController::class, 'index'])
            ->middleware('throttle:global')
            ->name('admin.pricing-rules.index');

        Route::put('pricing-rules', [PricingRuleController::class, 'update'])
            ->middleware('throttle:admin-write')
            ->name('admin.pricing-rules.update');

        Route::get('showtimes', [ShowtimeController::class, 'index'])
            ->middleware('throttle:global')
            ->name('admin.showtimes.index');

        Route::get('showtimes/create', [ShowtimeController::class, 'create'])
            ->middleware('throttle:global')
            ->name('admin.showtimes.create');

        Route::post('showtimes', [ShowtimeController::class, 'store'])
            ->middleware('throttle:admin-write')
            ->name('admin.showtimes.store');

        Route::get('showtimes/{showtime}/edit', [ShowtimeController::class, 'edit'])
            ->middleware('throttle:global')
            ->name('admin.showtimes.edit');

        Route::put('showtimes/{showtime}', [ShowtimeController::class, 'update'])
            ->middleware('throttle:admin-write')
            ->name('admin.showtimes.update');

        Route::delete('showtimes/{showtime}', [ShowtimeController::class, 'destroy'])
            ->middleware('throttle:admin-write')
            ->name('admin.showtimes.destroy');

        Route::middleware(['role:super_admin'])->group(function (): void {
            Route::get('films/create', [FilmController::class, 'create'])
                ->middleware('throttle:global')
                ->name('admin.films.create');

            Route::post('films', [FilmController::class, 'store'])
                ->middleware('throttle:admin-write')
                ->name('admin.films.store');

            Route::get('films/{film}/edit', [FilmController::class, 'edit'])
                ->middleware('throttle:global')
                ->name('admin.films.edit');

            Route::put('films/{film}', [FilmController::class, 'update'])
                ->middleware('throttle:admin-write')
                ->name('admin.films.update');

            Route::delete('films/{film}', [FilmController::class, 'destroy'])
                ->middleware(['password.confirm', 'throttle:admin-write'])
                ->name('admin.films.destroy');

            Route::post('films/{film}/restore', [FilmController::class, 'restore'])
                ->middleware('throttle:admin-write')
                ->name('admin.films.restore');

            Route::get('cinemas/create', [CinemaController::class, 'create'])
                ->middleware('throttle:global')
                ->name('admin.cinemas.create');

            Route::post('cinemas', [CinemaController::class, 'store'])
                ->middleware('throttle:admin-write')
                ->name('admin.cinemas.store');

            Route::post('cinemas/{cinema}/disable', [CinemaController::class, 'disable'])
                ->middleware(['password.confirm', 'throttle:admin-write'])
                ->name('admin.cinemas.disable');

            Route::post('cinemas/{cinema}/enable', [CinemaController::class, 'enable'])
                ->middleware('throttle:admin-write')
                ->name('admin.cinemas.enable');

            Route::get('staff', [StaffController::class, 'index'])
                ->middleware('throttle:global')
                ->name('admin.staff.index');

            Route::get('staff/create', [StaffController::class, 'create'])
                ->middleware('throttle:global')
                ->name('admin.staff.create');

            Route::post('staff', [StaffController::class, 'store'])
                ->middleware(['password.confirm', 'throttle:admin-write'])
                ->name('admin.staff.store');

            Route::get('staff/{user}', [StaffController::class, 'show'])
                ->middleware('throttle:global')
                ->name('admin.staff.show');

            Route::get('staff/{user}/edit', [StaffController::class, 'edit'])
                ->middleware('throttle:global')
                ->name('admin.staff.edit');

            Route::put('staff/{user}', [StaffController::class, 'update'])
                ->middleware([RequirePasswordConfirmationOnStaffPrivilegeChange::class, 'throttle:admin-write'])
                ->name('admin.staff.update');

            Route::post('staff/{user}/lock', [StaffLockController::class, 'lock'])
                ->middleware(['password.confirm', 'throttle:admin-write'])
                ->name('admin.staff.lock');

            Route::post('staff/{user}/unlock', [StaffLockController::class, 'unlock'])
                ->middleware(['password.confirm', 'throttle:admin-write'])
                ->name('admin.staff.unlock');

            Route::post('staff/{user}/resend-invitation', StaffInvitationController::class)
                ->middleware(['throttle:admin-write', 'throttle:5,1'])
                ->name('admin.staff.invitation');

            Route::post('staff/{user}/reset-two-factor', StaffTwoFactorController::class)
                ->middleware(['password.confirm', 'throttle:admin-write'])
                ->name('admin.staff.reset-2fa');

            Route::get('customers', [CustomerController::class, 'index'])
                ->middleware('throttle:global')
                ->name('admin.customers.index');

            Route::get('customers/{user}', [CustomerController::class, 'show'])
                ->middleware('throttle:global')
                ->name('admin.customers.show');

            Route::post('customers/{user}/lock', [CustomerLockController::class, 'lock'])
                ->middleware(['password.confirm', 'throttle:admin-write'])
                ->name('admin.customers.lock');

            Route::post('customers/{user}/unlock', [CustomerLockController::class, 'unlock'])
                ->middleware(['password.confirm', 'throttle:admin-write'])
                ->name('admin.customers.unlock');

            Route::get('config', [ConfigController::class, 'show'])
                ->middleware('throttle:global')
                ->name('admin.config.show');
        });
    });
