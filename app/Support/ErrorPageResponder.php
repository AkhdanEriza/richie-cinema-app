<?php

declare(strict_types=1);

namespace App\Support;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ErrorPageResponder
{
    /**
     * @var array<int, string>
     */
    private const STATUS_COMPONENTS = [
        403 => 'errors/403',
        404 => 'errors/404',
        419 => 'errors/419',
        429 => 'errors/429',
        500 => 'errors/500',
        503 => 'errors/503',
    ];

    /**
     * @var array<int, array{title: string, description: string}>
     */
    private const FALLBACK_COPY = [
        403 => [
            'title' => 'Akses ditolak',
            'description' => 'Kamu tidak punya izin untuk membuka halaman ini.',
        ],
        404 => [
            'title' => 'Halaman tidak ditemukan',
            'description' => 'Halaman yang kamu cari tidak ada atau sudah dipindahkan.',
        ],
        419 => [
            'title' => 'Sesi berakhir',
            'description' => 'Sesi kamu sudah berakhir. Muat ulang halaman lalu coba lagi.',
        ],
        429 => [
            'title' => 'Terlalu banyak permintaan',
            'description' => 'Tunggu sebentar sebelum mencoba lagi.',
        ],
        500 => [
            'title' => 'Terjadi kesalahan',
            'description' => 'Maaf, ada gangguan di sisi kami. Coba lagi sebentar lagi.',
        ],
        503 => [
            'title' => 'Layanan belum tersedia',
            'description' => 'Layanan sedang tidak tersedia. Kembali lagi sebentar lagi, ya.',
        ],
    ];

    /**
     * @var list<string>
     */
    private const PRESERVED_HEADERS = [
        'Retry-After',
        'X-RateLimit-Limit',
        'X-RateLimit-Remaining',
        'X-RateLimit-Reset',
        'X-Request-Id',
    ];

    public function __construct(
        private readonly HandleInertiaRequests $inertiaMiddleware,
        private readonly SafeRedirect $safeRedirect,
    ) {}

    public function respond(Response $response, Throwable $exception, Request $request): Response
    {
        $status = $response->getStatusCode();

        if (! array_key_exists($status, self::STATUS_COMPONENTS)) {
            return $response;
        }

        if ($request->is('api/*', 'webhooks/*', 'csp-report')) {
            return $response;
        }

        if (! $request->header('X-Inertia') && $request->expectsJson()) {
            return $response;
        }

        if ($status === 500 && (bool) config('app.debug', false)) {
            return $response;
        }

        $retryAfter = $this->parseRetryAfterSeconds($response->headers->get('Retry-After'));

        $props = ['status' => $status];

        if (in_array($status, [429, 503], true)) {
            $props['retryAfter'] = $retryAfter;
        }

        if (in_array($status, [419, 429, 500, 503], true) && ! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            $props['reloadUrl'] = $this->resolveSafeReloadUrl($request);
        }

        try {
            Inertia::setRootView('app');
            Inertia::version(fn (): ?string => $this->inertiaMiddleware->version($request));
            Inertia::share($this->resolveSafeSharedData($request));

            $errorResponse = Inertia::render(self::STATUS_COMPONENTS[$status], $props)
                ->toResponse($request)
                ->setStatusCode($status);

            $this->copyPreservedHeaders($response, $errorResponse);
            $errorResponse->headers->set('Cache-Control', 'private, no-store');

            return $errorResponse;
        } catch (Throwable) {
            return $this->fallbackHtmlResponse($status, $retryAfter, $response);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveSafeSharedData(Request $request): array
    {
        try {
            return $this->inertiaMiddleware->share($request);
        } catch (Throwable) {
            $appName = config('app.name', 'Richie Cinema');
            $locale = config('app.locale', 'id');

            return [
                'name' => is_string($appName) ? $appName : 'Richie Cinema',
                'auth' => ['user' => null],
                'flash' => [
                    'success' => null,
                    'error' => null,
                    'info' => null,
                    'conflicts' => [],
                ],
                'app' => [
                    'name' => is_string($appName) ? $appName : 'Richie Cinema',
                    'demo_mode' => (bool) config('richie_cinema.demo.mode', false),
                    'payment_simulation' => (bool) config('richie_cinema.payment.simulation', false),
                    'locale' => is_string($locale) ? $locale : 'id',
                ],
                'server_now' => now()->utc()->toIso8601String(),
                'sidebarOpen' => true,
            ];
        }
    }

    private function resolveSafeReloadUrl(Request $request): string
    {
        $referer = $request->headers->get('Referer');

        if (! is_string($referer) || ! $this->safeRedirect->isSafeInternalUrl($referer, $request)) {
            return '/';
        }

        $parsed = parse_url($referer);

        if (! is_array($parsed)) {
            return '/';
        }

        $path = $parsed['path'] ?? '/';

        if (! str_starts_with($path, '/')) {
            return '/';
        }

        $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?'.$parsed['query'] : '';

        return $path.$query;
    }

    private function parseRetryAfterSeconds(?string $headerValue): ?int
    {
        if ($headerValue === null) {
            return null;
        }

        $trimmed = trim($headerValue);

        if ($trimmed === '') {
            return null;
        }

        if (ctype_digit($trimmed)) {
            return max(0, (int) $trimmed);
        }

        $timestamp = strtotime($trimmed);

        if ($timestamp === false) {
            return null;
        }

        return max(0, $timestamp - now()->getTimestamp());
    }

    private function copyPreservedHeaders(Response $source, Response $target): void
    {
        foreach (self::PRESERVED_HEADERS as $headerName) {
            $value = $source->headers->get($headerName);

            if (is_string($value) && $value !== '') {
                $target->headers->set($headerName, $value);
            }
        }
    }

    private function fallbackHtmlResponse(int $status, ?int $retryAfter, Response $originalResponse): Response
    {
        $copy = self::FALLBACK_COPY[$status] ?? self::FALLBACK_COPY[500];
        $title = htmlspecialchars($copy['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $description = htmlspecialchars($copy['description'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $retryNote = $retryAfter !== null && $retryAfter > 0
            ? sprintf('<p>Coba lagi dalam %d detik.</p>', $retryAfter)
            : '';

        $html = sprintf(
            '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>%s - Richie Cinema</title></head><body><main><h1>%s</h1><p>%s</p>%s<p><a href="/">Kembali ke Beranda</a></p></main></body></html>',
            $title,
            $title,
            $description,
            $retryNote,
        );

        $fallbackResponse = response($html, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);

        $this->copyPreservedHeaders($originalResponse, $fallbackResponse);
        $fallbackResponse->headers->set('Cache-Control', 'private, no-store');

        return $fallbackResponse;
    }
}
