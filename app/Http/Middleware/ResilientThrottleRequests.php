<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\RateLimitCatalog;
use Closure;
use Illuminate\Contracts\Redis\LimiterTimeoutException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\MissingRateLimiterException;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Log;
use RedisException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

final class ResilientThrottleRequests extends ThrottleRequests
{
    private const ACTIVE_LIMITER_ATTRIBUTE = '_richie_active_limiter';

    /**
     * Handle an incoming request.
     *
     * @param  Request  $request
     * @param  int|string  $maxAttempts
     * @param  float|int  $decayMinutes
     * @param  string  $prefix
     */
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = ''): Response
    {
        $previousLimiter = $request->attributes->get(self::ACTIVE_LIMITER_ATTRIBUTE);
        $limiterName = is_string($maxAttempts) && ! is_numeric($maxAttempts) ? $maxAttempts : 'numeric';
        $request->attributes->set(self::ACTIVE_LIMITER_ATTRIBUTE, $limiterName);

        try {
            return match (func_num_args()) {
                3 => parent::handle($request, $next, $maxAttempts),
                4 => parent::handle($request, $next, $maxAttempts, $decayMinutes),
                default => parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix),
            };
        } finally {
            if ($previousLimiter === null) {
                $request->attributes->remove(self::ACTIVE_LIMITER_ATTRIBUTE);
            } else {
                $request->attributes->set(self::ACTIVE_LIMITER_ATTRIBUTE, $previousLimiter);
            }
        }
    }

    /**
     * Handle an incoming request with fail-open/fail-closed Redis resilience (OD-59).
     *
     * @param  Request  $request
     * @param  array<int, object>  $limits
     */
    protected function handleRequest($request, Closure $next, array $limits): Response
    {
        $activeLimiter = $request->attributes->get(self::ACTIVE_LIMITER_ATTRIBUTE);
        $limiterName = is_string($activeLimiter) && $activeLimiter !== '' ? $activeLimiter : 'numeric';

        try {
            foreach ($limits as $limit) {
                /** @var object{key: string, maxAttempts: int, decaySeconds: int, afterCallback: (callable(Response): bool)|null, responseCallback: (callable(Request, array<string, mixed>): Response)|null} $limit */
                if ($this->limiter->tooManyAttempts($limit->key, $limit->maxAttempts)) {
                    throw $this->buildException($request, $limit->key, $limit->maxAttempts, $limit->responseCallback);
                }
            }

            foreach ($limits as $limit) {
                /** @var object{key: string, maxAttempts: int, decaySeconds: int, afterCallback: (callable(Response): bool)|null, responseCallback: (callable(Request, array<string, mixed>): Response)|null} $limit */
                if (! $limit->afterCallback) {
                    $this->limiter->hit($limit->key, $limit->decaySeconds);
                }
            }
        } catch (Throwable $exception) {
            if (! $this->isStoreFailure($exception)) {
                throw $exception;
            }

            return $this->handleStoreFailure($request, $next, $limiterName, $exception);
        }

        $response = $next($request);

        try {
            foreach ($limits as $limit) {
                /** @var object{key: string, maxAttempts: int, decaySeconds: int, afterCallback: (callable(Response): bool)|null, responseCallback: (callable(Request, array<string, mixed>): Response)|null} $limit */
                if ($limit->afterCallback && ($limit->afterCallback)($response)) {
                    $this->limiter->hit($limit->key, $limit->decaySeconds);
                }

                $response = $this->addHeaders(
                    $response,
                    $limit->maxAttempts,
                    $this->calculateRemainingAttempts($limit->key, $limit->maxAttempts)
                );
            }
        } catch (Throwable $exception) {
            if (! $this->isStoreFailure($exception)) {
                throw $exception;
            }

            Log::warning('rate_limiter.store_unavailable', [
                'limiter' => $limiterName,
                'policy' => RateLimitCatalog::shouldFailClosed($limiterName) ? 'fail_closed' : 'fail_open',
                'stage' => 'after_response',
                'route' => (string) ($request->route()?->getName() ?? ''),
                'exception' => $exception::class,
            ]);
        }

        return $response;
    }

    private function isStoreFailure(Throwable $exception): bool
    {
        if (
            $exception instanceof ThrottleRequestsException
            || $exception instanceof HttpResponseException
            || $exception instanceof MissingRateLimiterException
        ) {
            return false;
        }

        $current = $exception;

        while ($current !== null) {
            if ($current instanceof RedisException || $current instanceof LimiterTimeoutException) {
                return true;
            }

            $current = $current->getPrevious();
        }

        return false;
    }

    private function handleStoreFailure(Request $request, Closure $next, string $limiterName, Throwable $exception): Response
    {
        $failClosed = RateLimitCatalog::shouldFailClosed($limiterName);

        Log::warning('rate_limiter.store_unavailable', [
            'limiter' => $limiterName,
            'policy' => $failClosed ? 'fail_closed' : 'fail_open',
            'route' => (string) ($request->route()?->getName() ?? ''),
            'exception' => $exception::class,
        ]);

        if ($failClosed) {
            throw new ServiceUnavailableHttpException(
                60,
                'Layanan sedang tidak tersedia. Kembali lagi sebentar lagi, ya.',
            );
        }

        return $next($request);
    }
}
