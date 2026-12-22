<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\TicketValidationOutcome;
use App\Models\TicketValidation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TicketValidation
 */
final class TicketValidationResource extends JsonResource
{
    /**
     * @return array{
     *     outcome: string,
     *     outcome_label: string,
     *     attempted_at: string,
     *     film_title: string|null,
     *     studio_name: string|null,
     *     studio_type: string|null,
     *     seat_label: string|null,
     *     starts_at: string|null,
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var TicketValidation $validation */
        $validation = $this->resource;

        return self::format($validation);
    }

    /**
     * @return array{
     *     outcome: string,
     *     outcome_label: string,
     *     attempted_at: string,
     *     film_title: string|null,
     *     studio_name: string|null,
     *     studio_type: string|null,
     *     seat_label: string|null,
     *     starts_at: string|null,
     * }
     */
    public static function format(TicketValidation $validation): array
    {
        $exposeTicketDetails = ! in_array($validation->outcome, [
            TicketValidationOutcome::RejectedInvalidToken,
            TicketValidationOutcome::RejectedNotFound,
        ], true);

        $ticket = $exposeTicketDetails ? $validation->ticket : null;
        $bookingSeat = $ticket?->bookingSeat;
        $seat = $bookingSeat?->seat;
        $showtime = $bookingSeat?->booking?->showtime;
        $film = $showtime?->film;
        $studio = $showtime?->studio;

        return [
            'outcome' => $validation->outcome->value,
            'outcome_label' => self::outcomeLabel($validation->outcome),
            'attempted_at' => (string) $validation->attempted_at->utc()->toIso8601String(),
            'film_title' => $film?->title,
            'studio_name' => $studio?->name,
            'studio_type' => $studio?->type->value,
            'seat_label' => $seat !== null ? $seat->row_label.$seat->number : null,
            'starts_at' => $showtime !== null ? (string) $showtime->starts_at->utc()->toIso8601String() : null,
        ];
    }

    private static function outcomeLabel(TicketValidationOutcome $outcome): string
    {
        return match ($outcome) {
            TicketValidationOutcome::Accepted => 'Tiket valid',
            TicketValidationOutcome::RejectedAlreadyUsed => 'Tiket sudah dipakai',
            TicketValidationOutcome::RejectedOutsideWindow => 'Belum waktunya atau sudah berakhir',
            TicketValidationOutcome::RejectedInvalidToken,
            TicketValidationOutcome::RejectedNotFound,
            TicketValidationOutcome::RejectedNotValid => 'Tidak ditemukan atau tidak berlaku',
        };
    }
}
