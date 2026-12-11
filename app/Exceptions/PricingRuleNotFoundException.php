<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\DayType;
use App\Enums\StudioType;
use RuntimeException;

final class PricingRuleNotFoundException extends RuntimeException
{
    public static function forStudioAndDay(int $cinemaId, StudioType $studioType, DayType $dayType): self
    {
        return new self(sprintf(
            'Aturan harga tidak ditemukan untuk bioskop #%d (%s, %s).',
            $cinemaId,
            $studioType->value,
            $dayType->value,
        ));
    }
}
