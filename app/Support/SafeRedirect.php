<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

final class SafeRedirect
{
    public function intended(Request $request, User $user): string
    {
        $intended = $request->session()->pull('url.intended');

        if (is_string($intended) && $this->isSafeInternalUrl($intended, $request)) {
            return $intended;
        }

        return $this->defaultPathFor($user);
    }

    public function isSafeInternalUrl(string $url, Request $request): bool
    {
        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return false;
        }

        if (str_starts_with($url, '//') || str_starts_with($url, '/\\') || str_starts_with($url, '\\')) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return true;
        }

        $parsed = parse_url($url);

        if (! is_array($parsed) || isset($parsed['user']) || isset($parsed['pass'])) {
            return false;
        }

        $scheme = isset($parsed['scheme']) ? strtolower($parsed['scheme']) : '';
        $host = isset($parsed['host']) ? strtolower($parsed['host']) : '';
        $port = $this->effectivePort($scheme, $parsed['port'] ?? null);

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || $port === null) {
            return false;
        }

        foreach ($this->trustedOrigins($request) as $origin) {
            if ($origin['scheme'] === $scheme && $origin['host'] === $host && $origin['port'] === $port) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{scheme: string, host: string, port: int}>
     */
    private function trustedOrigins(Request $request): array
    {
        $origins = [];

        $requestScheme = strtolower($request->getScheme());
        $requestHost = strtolower($request->getHost());
        $rawRequestPort = $request->getPort();
        $parsedRequestPort = is_int($rawRequestPort)
            ? $rawRequestPort
            : (is_string($rawRequestPort) && ctype_digit($rawRequestPort) ? (int) $rawRequestPort : null);
        $requestPort = $this->effectivePort($requestScheme, $parsedRequestPort);

        if (in_array($requestScheme, ['http', 'https'], true) && $requestHost !== '' && $requestPort !== null) {
            $origins[] = [
                'scheme' => $requestScheme,
                'host' => $requestHost,
                'port' => $requestPort,
            ];
        }

        $appUrl = config('app.url');
        $appParsed = is_string($appUrl) ? parse_url($appUrl) : false;

        if (is_array($appParsed)) {
            $appScheme = isset($appParsed['scheme']) ? strtolower($appParsed['scheme']) : '';
            $appHost = isset($appParsed['host']) ? strtolower($appParsed['host']) : '';
            $appPort = $this->effectivePort($appScheme, $appParsed['port'] ?? null);

            if (in_array($appScheme, ['http', 'https'], true) && $appHost !== '' && $appPort !== null) {
                $origins[] = [
                    'scheme' => $appScheme,
                    'host' => $appHost,
                    'port' => $appPort,
                ];
            }
        }

        return $origins;
    }

    private function effectivePort(string $scheme, ?int $port): ?int
    {
        if ($port !== null) {
            return $port;
        }

        return match ($scheme) {
            'http' => 80,
            'https' => 443,
            default => null,
        };
    }

    public function defaultPathFor(User $user): string
    {
        return match ($user->role) {
            UserRole::Customer => route('home', absolute: false),
            UserRole::Validator => Route::has('validator.dashboard')
                ? route('validator.dashboard', absolute: false)
                : '/validator',
            UserRole::CinemaAdmin, UserRole::SuperAdmin => $user->hasEnabledTwoFactorAuthentication()
                ? (Route::has('admin.dashboard') ? route('admin.dashboard', absolute: false) : '/admin')
                : (Route::has('settings.two-factor.show') ? route('settings.two-factor.show', absolute: false) : '/settings/security'),
        };
    }
}
