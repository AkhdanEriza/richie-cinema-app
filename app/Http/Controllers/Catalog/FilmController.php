<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\GetFilmDetail;
use App\Actions\Catalog\ListFilms;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\FilmIndexRequest;
use App\Http\Requests\Catalog\FilmShowRequest;
use Inertia\Inertia;
use Inertia\Response;

final class FilmController extends Controller
{
    public function index(FilmIndexRequest $request, ListFilms $listFilms): Response
    {
        /** @var array{q?: string|null, genre?: string|null, status?: string|null, sort?: string, page?: int} $validated */
        $validated = $request->validated();

        return Inertia::render('public/films/index', $listFilms->handle($validated));
    }

    public function show(FilmShowRequest $request, string $film, GetFilmDetail $getFilmDetail): Response
    {
        /** @var array{date?: string|null, cinema?: string|null, studio_type?: string|null} $validated */
        $validated = $request->validated();

        return Inertia::render('public/films/show', $getFilmDetail->handle($film, $validated));
    }
}
