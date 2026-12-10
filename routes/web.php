<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')
    ->middleware('throttle:global')
    ->name('home');

Route::middleware(['auth', 'account.not-locked', 'session.policy', 'verified', 'two-factor.required', 'no-store', 'throttle:global'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/auth.php';
require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
