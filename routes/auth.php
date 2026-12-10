<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\StaffInvitationController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\ConfirmablePasswordController;
use Laravel\Fortify\Http\Controllers\ConfirmedPasswordStatusController;
use Laravel\Fortify\Http\Controllers\ConfirmedTwoFactorAuthenticationController;
use Laravel\Fortify\Http\Controllers\NewPasswordController;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Laravel\Fortify\Http\Controllers\RecoveryCodeController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticationController;
use Laravel\Fortify\Http\Controllers\TwoFactorQrCodeController;
use Laravel\Fortify\Http\Controllers\TwoFactorSecretKeyController;

$guard = is_string($configuredGuard = config('fortify.guard')) ? $configuredGuard : 'web';
$authMiddleware = is_string($configuredAuth = config('fortify.auth_middleware')) ? $configuredAuth : 'auth';
$loginLimiter = is_string($configuredLoginLimiter = config('fortify.limiters.login')) ? $configuredLoginLimiter : null;
$twoFactorLimiter = is_string($configuredTwoFactorLimiter = config('fortify.limiters.two-factor')) ? $configuredTwoFactorLimiter : null;

Route::middleware(['no-store'])->group(function () use ($guard, $authMiddleware, $loginLimiter, $twoFactorLimiter): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])
        ->middleware(['guest:'.$guard])
        ->name('login');

    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware(array_filter([
            'guest:'.$guard,
            $loginLimiter !== null ? 'throttle:'.$loginLimiter : null,
        ]))
        ->name('login.store');

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
        ->middleware([$authMiddleware.':'.$guard, 'throttle:global'])
        ->name('logout');

    if (Features::enabled(Features::resetPasswords())) {
        Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])
            ->middleware(['guest:'.$guard, 'throttle:password-reset'])
            ->name('password.request');

        Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
            ->middleware(['guest:'.$guard, 'throttle:password-reset'])
            ->name('password.email');

        Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])
            ->middleware(['guest:'.$guard, 'throttle:password-reset'])
            ->name('password.reset');

        Route::post('/reset-password', [NewPasswordController::class, 'store'])
            ->middleware(['guest:'.$guard, 'throttle:password-reset'])
            ->name('password.update');
    }

    if (Features::enabled(Features::registration())) {
        Route::get('/register', [RegisteredUserController::class, 'create'])
            ->middleware(['guest:'.$guard])
            ->name('register');

        Route::post('/register', [RegisteredUserController::class, 'store'])
            ->middleware(['guest:'.$guard, 'throttle:register'])
            ->name('register.store');
    }

    if (Features::enabled(Features::emailVerification())) {
        Route::get('/email/verify', EmailVerificationPromptController::class)
            ->middleware('throttle:global')
            ->name('verification.notice');

        Route::get('/email/verify/{ulid}/{hash}', VerifyEmailController::class)
            ->middleware(['signed', 'throttle:verification'])
            ->name('verification.verify');

        Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
            ->middleware(['throttle:verification'])
            ->name('verification.send');
    }

    Route::get('/user/confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->middleware([$authMiddleware.':'.$guard, 'throttle:global'])
        ->name('password.confirm');

    Route::get('/user/confirmed-password-status', [ConfirmedPasswordStatusController::class, 'show'])
        ->middleware([$authMiddleware.':'.$guard, 'throttle:global'])
        ->name('password.confirmation');

    Route::post('/user/confirm-password', [ConfirmablePasswordController::class, 'store'])
        ->middleware([$authMiddleware.':'.$guard, 'throttle:global'])
        ->name('password.confirm.store');

    if (Features::enabled(Features::twoFactorAuthentication())) {
        Route::get('/two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'create'])
            ->middleware(['guest:'.$guard])
            ->name('two-factor.login');

        Route::post('/two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'store'])
            ->middleware(array_filter([
                'guest:'.$guard,
                $twoFactorLimiter !== null ? 'throttle:'.$twoFactorLimiter : null,
            ]))
            ->name('two-factor.login.store');

        $twoFactorMiddleware = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirmPassword')
            ? [$authMiddleware.':'.$guard, 'account.not-locked', 'session.policy', 'password.confirm', 'throttle:two-factor']
            : [$authMiddleware.':'.$guard, 'account.not-locked', 'session.policy', 'throttle:two-factor'];

        Route::post('/user/two-factor-authentication', [TwoFactorAuthenticationController::class, 'store'])
            ->middleware($twoFactorMiddleware)
            ->name('two-factor.enable');

        Route::post('/user/confirmed-two-factor-authentication', [ConfirmedTwoFactorAuthenticationController::class, 'store'])
            ->middleware($twoFactorMiddleware)
            ->name('two-factor.confirm');

        Route::delete('/user/two-factor-authentication', [TwoFactorAuthenticationController::class, 'destroy'])
            ->middleware($twoFactorMiddleware)
            ->name('two-factor.disable');

        Route::get('/user/two-factor-qr-code', [TwoFactorQrCodeController::class, 'show'])
            ->middleware($twoFactorMiddleware)
            ->name('two-factor.qr-code');

        Route::get('/user/two-factor-secret-key', [TwoFactorSecretKeyController::class, 'show'])
            ->middleware($twoFactorMiddleware)
            ->name('two-factor.secret-key');

        Route::get('/user/two-factor-recovery-codes', [RecoveryCodeController::class, 'index'])
            ->middleware($twoFactorMiddleware)
            ->name('two-factor.recovery-codes');

        Route::post('/user/two-factor-recovery-codes', [RecoveryCodeController::class, 'store'])
            ->middleware($twoFactorMiddleware)
            ->name('two-factor.regenerate-recovery-codes');
    }

    Route::get('/invitations/{user:ulid}/accept', [StaffInvitationController::class, 'show'])
        ->middleware(['signed', 'throttle:password-reset'])
        ->name('invitations.accept.show');

    Route::post('/invitations/{user:ulid}/accept', [StaffInvitationController::class, 'store'])
        ->middleware(['signed', 'throttle:password-reset'])
        ->name('invitations.accept.store');
});
