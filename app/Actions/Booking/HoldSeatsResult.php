<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Models\Booking;

final readonly class HoldSeatsResult
{
    public function __construct(
        public Booking $booking,
        public bool $reusedExisting,
    ) {}
}
