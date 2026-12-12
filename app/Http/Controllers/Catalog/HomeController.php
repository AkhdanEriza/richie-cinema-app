<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\GetHomeCatalog;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends Controller
{
    public function __invoke(GetHomeCatalog $getHomeCatalog): Response
    {
        return Inertia::render('public/home', $getHomeCatalog->handle());
    }
}
