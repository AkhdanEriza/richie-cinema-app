<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateCinema;
use App\Actions\Admin\DisableCinema;
use App\Actions\Admin\EnableCinema;
use App\Actions\Admin\ListAdminCinemas;
use App\Actions\Admin\UpdateCinema;
use App\Authorization\CinemaScope;
use App\Authorization\ScopedFinder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CinemaIndexRequest;
use App\Http\Requests\Admin\CinemaStoreRequest;
use App\Http\Requests\Admin\CinemaUpdateRequest;
use App\Http\Resources\Admin\AdminCinemaResource;
use App\Models\Cinema;
use App\Models\User;
use App\Support\AdminPageContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class CinemaController extends Controller
{
    public function index(
        CinemaIndexRequest $request,
        ListAdminCinemas $listCinemas,
        AdminPageContext $context,
    ): Response {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);

        /** @var array{q: string|null, page: int, per_page: int, sort: string, direction: string} $validated */
        $validated = $request->validated();

        return Inertia::render('admin/cinemas/index', [
            ...$listCinemas->handle($scope, $validated),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function create(
        Request $request,
        AdminPageContext $context,
    ): Response {
        Gate::authorize('create', Cinema::class);

        $actor = $request->user();
        assert($actor instanceof User);

        return Inertia::render('admin/cinemas/form', [
            'cinema' => null,
            'admin' => $context->forUser($actor),
        ]);
    }

    public function store(
        CinemaStoreRequest $request,
        CreateCinema $createCinema,
    ): RedirectResponse {
        Gate::authorize('create', Cinema::class);

        $actor = $request->user();
        assert($actor instanceof User);

        /** @var array{slug: string, name: string, city: string, address: string, phone?: string|null} $validated */
        $validated = $request->validated();

        $createCinema->handle($actor, $validated, $request);

        return to_route('admin.cinemas.index')->with('flash.success', __('messages.admin.cinema_created'));
    }

    public function edit(
        Request $request,
        string $cinema,
        ScopedFinder $finder,
        AdminPageContext $context,
    ): Response {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $model = $finder->findBySlug(Cinema::class, $scope, $cinema, 'id');

        Gate::authorize('update', $model);

        return Inertia::render('admin/cinemas/form', [
            'cinema' => (new AdminCinemaResource($model))->resolve(),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function update(
        CinemaUpdateRequest $request,
        string $cinema,
        ScopedFinder $finder,
        UpdateCinema $updateCinema,
    ): RedirectResponse {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $model = $finder->findBySlug(Cinema::class, $scope, $cinema, 'id');

        Gate::authorize('update', $model);

        /** @var array{name: string, address: string, phone?: string|null, city?: string, updated_at: string} $validated */
        $validated = $request->validated();

        $updateCinema->handle($actor, $model, $validated, $request);

        return to_route('admin.cinemas.index')->with('flash.success', __('messages.admin.cinema_updated'));
    }

    public function disable(
        Request $request,
        string $cinema,
        ScopedFinder $finder,
        DisableCinema $disableCinema,
    ): RedirectResponse {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $model = $finder->findBySlug(Cinema::class, $scope, $cinema, 'id');

        Gate::authorize('disable', $model);

        $disableCinema->handle($actor, $model, $request);

        return to_route('admin.cinemas.index')->with('flash.success', __('messages.admin.cinema_disabled'));
    }

    public function enable(
        Request $request,
        string $cinema,
        ScopedFinder $finder,
        EnableCinema $enableCinema,
    ): RedirectResponse {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $model = $finder->findBySlug(Cinema::class, $scope, $cinema, 'id');

        Gate::authorize('disable', $model);

        $enableCinema->handle($actor, $model, $request);

        return to_route('admin.cinemas.index')->with('flash.success', __('messages.admin.cinema_enabled'));
    }
}
