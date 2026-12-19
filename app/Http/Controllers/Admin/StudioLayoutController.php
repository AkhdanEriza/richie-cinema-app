<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\GetStudioLayout;
use App\Actions\Admin\UpdateStudioLayout;
use App\Authorization\CinemaScope;
use App\Authorization\ScopedFinder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StudioLayoutUpdateRequest;
use App\Models\Studio;
use App\Models\User;
use App\Support\AdminPageContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class StudioLayoutController extends Controller
{
    public function edit(
        Request $request,
        string $studio,
        ScopedFinder $finder,
        GetStudioLayout $getLayout,
        AdminPageContext $context,
    ): Response {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $model = $finder->findByUlid(Studio::class, $scope, $studio);

        Gate::authorize('update', $model);

        return Inertia::render('admin/studios/layout', [
            ...$getLayout->handle($model),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function update(
        StudioLayoutUpdateRequest $request,
        string $studio,
        ScopedFinder $finder,
        UpdateStudioLayout $updateLayout,
    ): RedirectResponse {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $model = $finder->findByUlid(Studio::class, $scope, $studio);

        Gate::authorize('update', $model);

        /** @var array{seats: list<array{row_label: string, number: int, grid_row: int, grid_col: int, is_enabled?: bool}>, updated_at: string} $validated */
        $validated = $request->validated();

        $updateLayout->handle($actor, $model, $validated, $request);

        return to_route('admin.studios.layout.edit', ['studio' => $model->ulid])
            ->with('flash.success', __('messages.admin.seat_layout_updated'));
    }
}
