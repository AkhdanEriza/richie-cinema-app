<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ListAdminAuditLogs;
use App\Authorization\CinemaScope;
use App\Enums\AuditCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AuditLogIndexRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AdminPageContext;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class AuditLogController extends Controller
{
    public function index(
        AuditLogIndexRequest $request,
        ListAdminAuditLogs $listAuditLogs,
        AdminPageContext $context,
    ): Response {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);

        /** @var array{q: string|null, category: string|null, event: string|null, actor: string|null, cinema: string|null, from: string|null, to: string|null, page: int, per_page: int, sort: string, direction: string} $validated */
        $validated = $request->validated();

        $requestedCategory = $validated['category'] !== null
            ? AuditCategory::tryFrom($validated['category'])
            : null;

        Gate::authorize('viewAny', [AuditLog::class, $scope, $requestedCategory]);

        return Inertia::render('admin/audit-logs/index', [
            ...$listAuditLogs->handle($scope, $validated),
            'admin' => $context->forUser($actor),
        ]);
    }
}
