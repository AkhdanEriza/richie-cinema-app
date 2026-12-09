<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $session = $request->hasSession() ? $request->session() : null;

        $appName = config('app.name', 'Richie Cinema');
        $locale = config('app.locale', 'id');

        return [
            ...parent::share($request),
            'name' => is_string($appName) ? $appName : 'Richie Cinema',
            'auth' => [
                'user' => $user instanceof User ? [
                    'name' => $user->name,
                    'role' => $user->role->value,
                    'email_verified' => $user->hasVerifiedEmail(),
                    'two_factor_enabled' => $user->hasEnabledTwoFactorAuthentication(),
                ] : null,
            ],
            'flash' => [
                'success' => $session?->get('flash.success') ?? $session?->get('status'),
                'error' => $session?->get('flash.error'),
                'info' => $session?->get('flash.info'),
                'conflicts' => $session?->get('flash.conflicts', []),
            ],
            'app' => [
                'name' => is_string($appName) ? $appName : 'Richie Cinema',
                'demo_mode' => (bool) config('richie_cinema.demo.mode', false),
                'payment_simulation' => (bool) config('richie_cinema.payment.simulation', false),
                'locale' => is_string($locale) ? $locale : 'id',
            ],
            'server_now' => now()->utc()->toIso8601String(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
