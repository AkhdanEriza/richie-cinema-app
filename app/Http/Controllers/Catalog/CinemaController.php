<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\GetCinemaDetail;
use App\Actions\Catalog\ListCinemas;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CinemaShowRequest;
use Inertia\Inertia;
use Inertia\Response;

final class CinemaController extends Controller
{
    public function index(ListCinemas $listCinemas): Response
    {
        return Inertia::render('public/cinemas/index', $listCinemas->handle());
    }

    public function show(CinemaShowRequest $request, string $cinema, GetCinemaDetail $getCinemaDetail): Response
    {
        /** @var array{date?: string|null} $validated */
        $validated = $request->validated();

        return Inertia::render('public/cinemas/show', $getCinemaDetail->handle($cinema, $validated));
    }
}
