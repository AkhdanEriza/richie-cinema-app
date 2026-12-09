<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

final class EnsureAccountNotLocked
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->locked_at !== null) {
            $request->attributes->set('auth.skip_logout_audit', true);

            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Akun kamu dikunci. Hubungi pengelola.'], 401);
            }

            return redirect()
                ->route('login')
                ->withErrors([Fortify::username() => 'Akun kamu dikunci. Hubungi pengelola.']);
        }

        return $next($request);
    }
}
