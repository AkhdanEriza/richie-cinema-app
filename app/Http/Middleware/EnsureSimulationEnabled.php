<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureSimulationEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('richie_cinema.payment.simulation') !== true) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Mode simulasi pembayaran sedang tidak aktif.',
                ], 503);
            }

            abort(503, 'Mode simulasi pembayaran sedang tidak aktif.');
        }

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
