<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\AuditCategory;
use App\Models\User;
use App\Support\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureRole
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! in_array($user->role->value, $roles, true)) {
            if ($user instanceof User && ($request->routeIs('admin.*') || $request->is('admin', 'admin/*'))) {
                $this->auditLogger->log(
                    category: AuditCategory::Security,
                    event: 'security.access_denied',
                    actor: $user,
                    subjectType: User::class,
                    subjectId: $user->id,
                    request: $request,
                    metadata: [
                        'route' => (string) ($request->route()?->getName() ?? ''),
                        'role' => $user->role->value,
                    ],
                );

                $request->attributes->set('security.access_denied_logged', true);
            }

            abort(403);
        }

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
