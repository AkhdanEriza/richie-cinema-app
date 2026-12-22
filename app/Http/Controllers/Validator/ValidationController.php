<?php

declare(strict_types=1);

namespace App\Http\Controllers\Validator;

use App\Actions\Ticket\ValidateTicket;
use App\Enums\TicketValidationOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\Validator\ValidateTicketRequest;
use App\Http\Resources\TicketValidationResultResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Context;

final class ValidationController extends Controller
{
    public function store(ValidateTicketRequest $request, ValidateTicket $validateTicket): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array{value: string} $validated */
        $validated = $request->validated();

        $rawRequestId = $request->attributes->get('request_id');
        $requestId = is_string($rawRequestId) && $rawRequestId !== '' ? $rawRequestId : null;

        $result = $validateTicket->handle($user, $validated['value'], $requestId);

        if ($result->mode === 'code' && $result->outcome === TicketValidationOutcome::RejectedNotFound) {
            Context::addHidden('_richie_manual_code_not_found', true);
        } else {
            Context::forgetHidden('_richie_manual_code_not_found');
        }

        $request->session()->flash('validator.last_result', TicketValidationResultResource::format($result));

        return to_route('validator.dashboard', status: 303);
    }
}
