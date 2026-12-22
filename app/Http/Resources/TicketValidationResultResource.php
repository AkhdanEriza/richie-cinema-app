<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Actions\Ticket\ValidateTicketResult;
use App\Enums\TicketValidationOutcome;

final class TicketValidationResultResource
{
    /**
     * @return array{
     *     outcome: string,
     *     message: string,
     *     attempted_at: string,
     *     details: array{
     *         film_title: string|null,
     *         studio_name: string|null,
     *         studio_type: string|null,
     *         starts_at: string|null,
     *         ends_at: string|null,
     *         seat_label: string|null,
     *         used_at: string|null,
     *     }|null,
     * }
     */
    public static function format(ValidateTicketResult $result): array
    {
        $details = match ($result->outcome) {
            TicketValidationOutcome::Accepted => [
                'film_title' => $result->filmTitle,
                'studio_name' => $result->studioName,
                'studio_type' => $result->studioType,
                'starts_at' => $result->showtimeStartsAt?->utc()->toIso8601String(),
                'ends_at' => $result->showtimeEndsAt?->utc()->toIso8601String(),
                'seat_label' => $result->seatLabel,
                'used_at' => null,
            ],
            TicketValidationOutcome::RejectedAlreadyUsed => [
                'film_title' => null,
                'studio_name' => null,
                'studio_type' => null,
                'starts_at' => null,
                'ends_at' => null,
                'seat_label' => null,
                'used_at' => $result->usedAt?->utc()->toIso8601String(),
            ],
            TicketValidationOutcome::RejectedOutsideWindow => [
                'film_title' => null,
                'studio_name' => null,
                'studio_type' => null,
                'starts_at' => $result->showtimeStartsAt?->utc()->toIso8601String(),
                'ends_at' => $result->showtimeEndsAt?->utc()->toIso8601String(),
                'seat_label' => null,
                'used_at' => null,
            ],
            TicketValidationOutcome::RejectedInvalidToken,
            TicketValidationOutcome::RejectedNotFound,
            TicketValidationOutcome::RejectedNotValid => null,
        };

        return [
            'outcome' => $result->outcome->value,
            'message' => $result->message(),
            'attempted_at' => $result->attemptedAt->utc()->toIso8601String(),
            'details' => $details,
        ];
    }
}
