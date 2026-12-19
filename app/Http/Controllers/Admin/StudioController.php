<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateStudio;
use App\Actions\Admin\DeleteStudio;
use App\Actions\Admin\ListAdminStudios;
use App\Actions\Admin\UpdateStudio;
use App\Authorization\CinemaScope;
use App\Authorization\ScopedFinder;
use App\Enums\StudioType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StudioIndexRequest;
use App\Http\Requests\Admin\StudioStoreRequest;
use App\Http\Requests\Admin\StudioUpdateRequest;
use App\Http\Resources\Admin\AdminStudioResource;
use App\Models\Cinema;
use App\Models\Studio;
use App\Models\User;
use App\Support\AdminPageContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class StudioController extends Controller
{
    public function index(
        StudioIndexRequest $request,
        ListAdminStudios $listStudios,
        AdminPageContext $context,
    ): Response {
        Gate::authorize('viewAny', Studio::class);

        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);

        /** @var array{q: string|null, cinema: string|null, type: string|null, page: int, per_page: int, sort: string, direction: string} $validated */
        $validated = $request->validated();

        return Inertia::render('admin/studios/index', [
            ...$listStudios->handle($scope, $validated),
            'studio_types' => array_map(static fn (StudioType $type): string => $type->value, StudioType::cases()),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function create(
        Request $request,
        AdminPageContext $context,
    ): Response {
        Gate::authorize('create', Studio::class);

        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $cinemas = Cinema::query()
            ->forScope($scope)
            ->orderBy('name')
            ->get(['slug', 'name'])
            ->map(static fn (Cinema $cinema): array => [
                'slug' => $cinema->slug,
                'name' => $cinema->name,
            ])
            ->values()
            ->all();

        return Inertia::render('admin/studios/form', [
            'studio' => null,
            'cinemas' => $cinemas,
            'studio_types' => array_map(static fn (StudioType $type): string => $type->value, StudioType::cases()),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function store(
        StudioStoreRequest $request,
        ScopedFinder $finder,
        CreateStudio $createStudio,
    ): RedirectResponse {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);

        /** @var array{cinema?: string, name: string, type: string, grid_rows: int, grid_cols: int} $validated */
        $validated = $request->validated();

        $cinema = $scope->isAll()
            ? $finder->findBySlug(Cinema::class, $scope, $validated['cinema'] ?? '', 'id')
            : Cinema::query()->whereKey($scope->cinemaId())->firstOrFail();

        Gate::authorize('create', [Studio::class, $cinema->id]);

        $studio = $createStudio->handle($actor, $cinema, $validated, $request);

        return to_route('admin.studios.layout.edit', ['studio' => $studio->ulid])
            ->with('flash.success', __('messages.admin.studio_created'));
    }

    public function edit(
        Request $request,
        string $studio,
        ScopedFinder $finder,
        AdminPageContext $context,
    ): Response {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $model = $finder->findByUlid(Studio::class, $scope, $studio);

        Gate::authorize('update', $model);

        $model->load('cinema');
        $model->loadCount([
            'showtimes as showtimes_count' => static fn (Builder $q): Builder => $q->withoutGlobalScope(SoftDeletingScope::class),
            'seats',
        ]);

        return Inertia::render('admin/studios/form', [
            'studio' => (new AdminStudioResource($model))->resolve(),
            'cinemas' => [],
            'studio_types' => array_map(static fn (StudioType $type): string => $type->value, StudioType::cases()),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function update(
        StudioUpdateRequest $request,
        string $studio,
        ScopedFinder $finder,
        UpdateStudio $updateStudio,
    ): RedirectResponse {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $model = $finder->findByUlid(Studio::class, $scope, $studio);

        Gate::authorize('update', $model);

        /** @var array{name: string, type: string, grid_rows: int, grid_cols: int, updated_at: string} $validated */
        $validated = $request->validated();

        $updateStudio->handle($actor, $model, $validated, $request);

        return to_route('admin.studios.index')->with('flash.success', __('messages.admin.studio_updated'));
    }

    public function destroy(
        Request $request,
        string $studio,
        ScopedFinder $finder,
        DeleteStudio $deleteStudio,
    ): RedirectResponse {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $model = $finder->findByUlid(Studio::class, $scope, $studio);

        Gate::authorize('delete', $model);

        $deleteStudio->handle($actor, $model, $request);

        return to_route('admin.studios.index')->with('flash.success', __('messages.admin.studio_deleted'));
    }
}
