<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ListAdminCustomers;
use App\Actions\Admin\ViewAdminCustomer;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CustomerIndexRequest;
use App\Models\User;
use App\Support\AdminPageContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class CustomerController extends Controller
{
    public function index(
        CustomerIndexRequest $request,
        ListAdminCustomers $listCustomers,
        AdminPageContext $context,
    ): Response {
        Gate::authorize('viewAny', User::class);

        $actor = $request->user();
        assert($actor instanceof User);

        /** @var array{q: string|null, status: string, verified: string, page: int, per_page: int, sort: string, direction: string} $validated */
        $validated = $request->validated();

        return Inertia::render('admin/customers/index', [
            ...$listCustomers->handle($validated),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function show(
        Request $request,
        string $user,
        ViewAdminCustomer $viewCustomer,
        AdminPageContext $context,
    ): Response {
        if (! Str::isUlid($user)) {
            abort(404);
        }

        $target = User::query()
            ->where('ulid', $user)
            ->where('role', UserRole::Customer->value)
            ->firstOrFail();

        Gate::authorize('view', $target);

        $actor = $request->user();
        assert($actor instanceof User);

        return Inertia::render('admin/customers/show', [
            ...$viewCustomer->handle($actor, $target, $request),
            'permissions' => [
                'can_lock' => $target->locked_at === null && Gate::allows('lock', $target),
                'can_unlock' => $target->locked_at !== null && Gate::allows('lock', $target),
            ],
            'admin' => $context->forUser($actor),
        ]);
    }
}
