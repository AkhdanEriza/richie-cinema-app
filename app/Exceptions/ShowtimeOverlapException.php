<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Models\Showtime;
use RuntimeException;

final class ShowtimeOverlapException extends RuntimeException
{
    public static function forConflict(Showtime $conflictingShowtime): self
    {
        $startWib = $conflictingShowtime->starts_at->setTimezone('Asia/Jakarta')->format('Y-m-d H:i');
        $endWib = $conflictingShowtime->ends_at->setTimezone('Asia/Jakarta')->format('H:i');

        return new self(sprintf(
            'Jadwal bertabrakan dengan jadwal %s (%s-%s WIB) termasuk jeda pembersihan.',
            $conflictingShowtime->ulid,
            $startWib,
            $endWib,
        ));
    }
}
