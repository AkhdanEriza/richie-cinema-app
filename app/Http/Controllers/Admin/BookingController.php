<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ListAdminBookings;
use App\Actions\Admin\ViewAdminBooking;
use App\Authorization\CinemaScope;
use App\Authorization\ScopedFinder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BookingIndexRequest;
use App\Models\Booking;
use App\Models\User;
use App\Support\AdminPageContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class BookingController extends Controller
{
    public function index(
        BookingIndexRequest $request,
        ListAdminBookings $listBookings,
        AdminPageContext $context,
    ): Response {
        Gate::authorize('viewAny', Booking::class);

        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);

        /** @var array{q: string|null, status: string|null, showtime: string|null, cinema: string|null, from: string|null, to: string|null, page: int, per_page: int, sort: string, direction: string} $validated */
        $validated = $request->validated();

        return Inertia::render('admin/bookings/index', [
            ...$listBookings->handle($scope, $validated),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function show(
        Request $request,
        string $booking,
        ScopedFinder $finder,
        ViewAdminBooking $viewBooking,
        AdminPageContext $context,
    ): Response {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $bookingModel = $finder->findByUlid(Booking::class, $scope, $booking);

        Gate::authorize('view', $bookingModel);

        return Inertia::render('admin/bookings/show', [
            ...$viewBooking->handle($actor, $scope, $bookingModel, $request),
            'admin' => $context->forUser($actor),
        ]);
    }
}
