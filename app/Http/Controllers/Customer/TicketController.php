<?php

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Actions\Ticket\GetCustomerTicket;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class TicketController extends Controller
{
    public function show(
        Request $request,
        string $ticket,
        GetCustomerTicket $getCustomerTicket,
    ): Response {
        $user = $request->user();
        assert($user instanceof User);

        $model = Ticket::query()
            ->ownedBy($user)
            ->where('ulid', $ticket)
            ->with([
                'bookingSeat:id,booking_id,seat_id',
                'bookingSeat.booking:id,ulid,code,user_id,cinema_id,showtime_id,status,paid_at',
            ])
            ->firstOrFail();

        Gate::authorize('view', $model);

        return Inertia::render('customer/tickets/show', $getCustomerTicket->handle($model));
    }
}
