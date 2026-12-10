<?php

declare(strict_types=1);

namespace App\Logging;

use App\Models\User;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Throwable;

/**
 * Enriches log records with active HTTP request correlation fields without triggering lazy loading.
 */
final class EnrichLogContextProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly Application $app,
        private readonly LogRedactor $redactor,
    ) {}

    public function __invoke(LogRecord $record): LogRecord
    {
        if (! $this->app->bound('request')) {
            return $record;
        }

        /** @var mixed $request */
        $request = $this->app->make('request');

        if (! $request instanceof Request) {
            return $record;
        }

        $requestId = $request->attributes->get('request_id');

        if (! is_string($requestId) || $requestId === '') {
            return $record;
        }

        // Skip stale HTTP request state when a queued job runs with a different or missing request_id.
        if (($record->extra['request_id'] ?? null) !== $requestId) {
            return $record;
        }

        $extra = $record->extra;

        if (! isset($extra['route']) && ! isset($record->context['route'])) {
            $routeName = $request->route()?->getName();
            $extra['route'] = is_string($routeName) && $routeName !== ''
                ? $routeName
                : $this->redactor->maskPath($request->getPathInfo());
        }

        if (! isset($extra['method']) && ! isset($record->context['method'])) {
            $extra['method'] = $request->getMethod();
        }

        if (! isset($extra['ip']) && ! isset($record->context['ip'])) {
            $extra['ip'] = $request->ip();
        }

        // Never drop log records if auth/DB lookup fails while logging an error.
        try {
            $user = $request->user();
        } catch (Throwable) {
            $user = null;
        }

        if ($user instanceof User) {
            if (! isset($extra['user_ulid']) && ! isset($record->context['user_ulid'])) {
                $extra['user_ulid'] = $user->ulid;
            }

            if (! isset($extra['role']) && ! isset($record->context['role'])) {
                $extra['role'] = $user->role->value;
            }

            if (! isset($extra['cinema_id']) && ! isset($record->context['cinema_id'])) {
                $cinemaId = $user->loadedCinemaId();

                if ($cinemaId !== null) {
                    $extra['cinema_id'] = $cinemaId;
                }
            }
        }

        return $record->with(extra: $extra);
    }
}
