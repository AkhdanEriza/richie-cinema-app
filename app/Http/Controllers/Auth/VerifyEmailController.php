<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\VerifyEmailAddress;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class VerifyEmailController extends Controller
{
    public function __invoke(
        Request $request,
        string $ulid,
        string $hash,
        VerifyEmailAddress $verifyEmailAddress,
    ): RedirectResponse {
        $verifyEmailAddress->handle($ulid, $hash, $request);

        if ($request->user() !== null) {
            return redirect()
                ->intended(route('dashboard', absolute: false).'?verified=1')
                ->with('status', 'Email kamu sudah terverifikasi.');
        }

        return redirect()
            ->route('login')
            ->with('status', 'Email kamu sudah terverifikasi. Silakan masuk.');
    }
}
