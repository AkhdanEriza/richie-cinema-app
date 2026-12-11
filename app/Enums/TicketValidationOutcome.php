<?php

declare(strict_types=1);

namespace App\Enums;

enum TicketValidationOutcome: string
{
    case Accepted = 'accepted';
    case RejectedInvalidToken = 'rejected_invalid_token';
    case RejectedNotFound = 'rejected_not_found';
    case RejectedAlreadyUsed = 'rejected_already_used';
    case RejectedNotValid = 'rejected_not_valid';
    case RejectedOutsideWindow = 'rejected_outside_window';
}
