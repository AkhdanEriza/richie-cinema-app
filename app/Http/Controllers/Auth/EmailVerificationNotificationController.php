<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\ResendVerificationEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResendVerificationRequest;
use Illuminate\Http\RedirectResponse;

final class EmailVerificationNotificationController extends Controller
{
    public function store(
        ResendVerificationRequest $request,
        ResendVerificationEmail $resendVerificationEmail,
    ): RedirectResponse {
        /** @var array{email?: string} $validated */
        $validated = $request->validated();

        $sent = $resendVerificationEmail->handle(
            $request->user(),
            $validated['email'] ?? null,
        );

        if (! $sent) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        return redirect()
            ->route('verification.notice')
            ->with('status', 'verification-link-sent');
    }
}
