<?php

declare(strict_types=1);

namespace App\Contracts;

interface TicketTokenSigner
{
    public function sign(string $ticketUlid): string;

    public function hash(string $ticketUlid): string;
}
