<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\CinemaController;
use App\Http\Controllers\Admin\FilmController;
use App\Http\Controllers\Admin\PricingRuleController;
use App\Http\Controllers\Admin\ShowtimeController;
use App\Http\Controllers\Admin\StaffTwoFactorController;
use App\Http\Controllers\Admin\StudioController;
use App\Http\Controllers\Admin\StudioLayoutController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->middleware(['auth', 'account.not-locked', 'session.policy', 'role:cinema_admin,super_admin', 'two-factor.required', 'no-store'])
    ->group(function (): void {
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

            Route::post('staff/{user}/reset-two-factor', StaffTwoFactorController::class)
                ->middleware(['password.confirm', 'throttle:admin-write'])
                ->name('admin.staff.reset-2fa');
        });
    });
