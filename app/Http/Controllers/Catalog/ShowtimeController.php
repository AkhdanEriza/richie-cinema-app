<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalog;

use App\Actions\Booking\GetShowtimeSeatMap;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ShowtimeController extends Controller
{
    public function show(Request $request, string $showtime, GetShowtimeSeatMap $getShowtimeSeatMap): Response
    {
        $user = $request->user();

        return Inertia::render(
            'public/showtimes/show',
            $getShowtimeSeatMap->handle($showtime, $user instanceof User ? $user : null),
        );
    }
}
