<?php

declare(strict_types=1);

namespace App\Authorization;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Throwable;

final class MissingCinemaAssignment extends AccessDeniedHttpException
{
    public function __construct(
        string $message = 'Akun staf belum memiliki penugasan bioskop.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $previous);
    }
}
