<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->role->requiresTwoFactor() && ! $user->hasEnabledTwoFactorAuthentication()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Autentikasi dua faktor wajib diaktifkan sebelum melanjutkan.',
                ], 403);
            }

            return redirect()
                ->route('settings.two-factor.show')
                ->with('status', 'Aktifkan autentikasi dua faktor terlebih dahulu sebelum mengakses fitur ini.');
        }

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
