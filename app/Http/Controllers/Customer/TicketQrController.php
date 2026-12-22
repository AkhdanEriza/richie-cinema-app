<?php

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Actions\Ticket\RenderTicketQr;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class TicketQrController extends Controller
{
    public function __invoke(
        Request $request,
        string $ticket,
        RenderTicketQr $renderTicketQr,
    ): Response {
        $user = $request->user();
        assert($user instanceof User);

        $model = Ticket::query()
            ->ownedBy($user)
            ->where('ulid', $ticket)
            ->with([
                'bookingSeat:id,booking_id',
                'bookingSeat.booking:id,user_id,cinema_id',
            ])
            ->firstOrFail();

        Gate::authorize('renderQr', $model);

        return response($renderTicketQr->handle($model), 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
