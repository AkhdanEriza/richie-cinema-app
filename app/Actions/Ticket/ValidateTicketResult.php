<?php

declare(strict_types=1);

namespace App\Actions\Ticket;

use App\Enums\TicketValidationOutcome;
use Carbon\CarbonImmutable;

final readonly class ValidateTicketResult
{
    public function __construct(
        public TicketValidationOutcome $outcome,
        public string $mode,
        public CarbonImmutable $attemptedAt,
        public ?string $filmTitle = null,
        public ?string $studioName = null,
        public ?string $studioType = null,
        public ?CarbonImmutable $showtimeStartsAt = null,
        public ?CarbonImmutable $showtimeEndsAt = null,
        public ?string $seatLabel = null,
        public ?CarbonImmutable $usedAt = null,
    ) {}

    public function message(): string
    {
        $translated = __('messages.ticket_validation.'.$this->outcome->value);

        return is_string($translated) ? $translated : $this->outcome->value;
    }
}
