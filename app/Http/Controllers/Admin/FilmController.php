<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateFilm;
use App\Actions\Admin\DeleteFilm;
use App\Actions\Admin\GetFilmFormOptions;
use App\Actions\Admin\ListAdminFilms;
use App\Actions\Admin\RestoreFilm;
use App\Actions\Admin\UpdateFilm;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FilmIndexRequest;
use App\Http\Requests\Admin\FilmStoreRequest;
use App\Http\Requests\Admin\FilmUpdateRequest;
use App\Http\Resources\Admin\AdminFilmResource;
use App\Models\Film;
use App\Models\User;
use App\Support\AdminPageContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class FilmController extends Controller
{
    public function index(
        FilmIndexRequest $request,
        ListAdminFilms $listFilms,
        AdminPageContext $context,
    ): Response {
        Gate::authorize('viewAny', Film::class);

        $actor = $request->user();
        assert($actor instanceof User);

        /** @var array{q: string|null, page: int, per_page: int, sort: string, direction: string, scope: string} $validated */
        $validated = $request->validated();

        return Inertia::render('admin/films/index', [
            ...$listFilms->handle($validated),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function create(
        Request $request,
        GetFilmFormOptions $options,
        AdminPageContext $context,
    ): Response {
        Gate::authorize('create', Film::class);

        $actor = $request->user();
        assert($actor instanceof User);

        return Inertia::render('admin/films/form', [
            'film' => null,
            'options' => $options->handle(),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function store(
        FilmStoreRequest $request,
        CreateFilm $createFilm,
    ): RedirectResponse {
        Gate::authorize('create', Film::class);

        $actor = $request->user();
        assert($actor instanceof User);

        /** @var array{title: string, synopsis: string, duration_minutes: int, age_rating: string, release_date: string, genres: list<string>, poster: string, trailer_url?: string|null} $validated */
        $validated = $request->validated();

        $createFilm->handle($actor, $validated, $request);

        return to_route('admin.films.index')->with('flash.success', __('messages.admin.film_created'));
    }

    public function edit(
        Request $request,
        string $film,
        GetFilmFormOptions $options,
        AdminPageContext $context,
    ): Response {
        $model = Film::query()->with('genres')->where('slug', $film)->firstOrFail();

        Gate::authorize('update', $model);

        $actor = $request->user();
        assert($actor instanceof User);

        return Inertia::render('admin/films/form', [
            'film' => AdminFilmResource::detail($model)->resolve(),
            'options' => $options->handle(),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function update(
        FilmUpdateRequest $request,
        string $film,
        UpdateFilm $updateFilm,
    ): RedirectResponse {
        $model = Film::query()->where('slug', $film)->firstOrFail();

        Gate::authorize('update', $model);

        $actor = $request->user();
        assert($actor instanceof User);

        /** @var array{title: string, synopsis: string, duration_minutes: int, age_rating: string, release_date: string, genres: list<string>, poster: string, trailer_url?: string|null, updated_at: string} $validated */
        $validated = $request->validated();

        $updateFilm->handle($actor, $model, $validated, $request);

        return to_route('admin.films.index')->with('flash.success', __('messages.admin.film_updated'));
    }

    public function destroy(
        Request $request,
        string $film,
        DeleteFilm $deleteFilm,
    ): RedirectResponse {
        $model = Film::query()->where('slug', $film)->firstOrFail();

        Gate::authorize('delete', $model);

        $actor = $request->user();
        assert($actor instanceof User);

        $deleteFilm->handle($actor, $model, $request);

        return to_route('admin.films.index')->with('flash.success', __('messages.admin.film_deleted'));
    }

    public function restore(
        Request $request,
        string $film,
        RestoreFilm $restoreFilm,
    ): RedirectResponse {
        $model = Film::onlyTrashed()->where('slug', $film)->firstOrFail();

        Gate::authorize('restore', $model);

        $actor = $request->user();
        assert($actor instanceof User);

        $restoreFilm->handle($actor, $model, $request);

        return to_route('admin.films.index', ['scope' => 'trashed'])
            ->with('flash.success', __('messages.admin.film_restored'));
    }
}
