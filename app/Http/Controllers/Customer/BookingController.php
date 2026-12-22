<?php

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Actions\Booking\CancelBooking;
use App\Actions\Booking\GetCustomerBooking;
use App\Actions\Booking\HoldSeats;
use App\Actions\Booking\ListCustomerBookings;
use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\BookingIndexRequest;
use App\Http\Requests\Customer\HoldSeatsRequest;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class BookingController extends Controller
{
    public function index(
        BookingIndexRequest $request,
        ListCustomerBookings $listCustomerBookings,
    ): Response {
        Gate::authorize('viewAnyOwn', Booking::class);

        $user = $request->user();
        assert($user instanceof User);

        /** @var array{status: string|null, page: int} $validated */
        $validated = $request->validated();

        return Inertia::render('customer/bookings/index', $listCustomerBookings->handle($user, $validated));
    }

    public function store(
        HoldSeatsRequest $request,
        string $showtime,
        HoldSeats $holdSeats,
    ): RedirectResponse {
        Gate::authorize('create', Booking::class);

        $user = $request->user();
        assert($user instanceof User);

        /** @var array{seats: list<string>} $validated */
        $validated = $request->validated();

        $result = $holdSeats->handle($user, $showtime, $validated['seats'], $request);
        $response = to_route('bookings.show', ['booking' => $result->booking->ulid], 303);

        if ($result->reusedExisting) {
            return $response->with('flash.info', __('messages.booking.existing_pending'));
        }

        return $response;
    }

    public function show(
        Request $request,
        string $booking,
        GetCustomerBooking $getCustomerBooking,
    ): Response {
        $user = $request->user();
        assert($user instanceof User);

        $model = Booking::query()
            ->ownedBy($user)
            ->where('ulid', $booking)
            ->firstOrFail();

        Gate::authorize('view', $model);

        return Inertia::render('customer/bookings/show', $getCustomerBooking->handle($model));
    }

    public function cancel(
        Request $request,
        string $booking,
        CancelBooking $cancelBooking,
    ): RedirectResponse {
        $user = $request->user();
        assert($user instanceof User);

        $model = Booking::query()
            ->ownedBy($user)
            ->where('ulid', $booking)
            ->firstOrFail();

        Gate::authorize('cancel', $model);

        $updated = $cancelBooking->handle($user, $model->ulid, $request);
        $flashKey = $updated->status === BookingStatus::Cancelled ? 'flash.success' : 'flash.info';
        $flashMessage = $updated->status === BookingStatus::Cancelled
            ? __('messages.booking.cancelled')
            : __('messages.booking.already_expired');

        return to_route('bookings.show', ['booking' => $updated->ulid], 303)
            ->with($flashKey, $flashMessage);
    }
}
