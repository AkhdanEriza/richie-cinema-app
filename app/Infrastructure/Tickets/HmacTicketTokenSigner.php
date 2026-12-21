<?php

declare(strict_types=1);

namespace App\Infrastructure\Tickets;

use App\Contracts\TicketTokenSigner;
use App\Support\ShortCode;

final class HmacTicketTokenSigner implements TicketTokenSigner
{
    public function sign(string $ticketUlid): string
    {
        return ShortCode::ticketToken($ticketUlid);
    }

    public function hash(string $ticketUlid): string
    {
        return ShortCode::ticketTokenHash($ticketUlid);
    }
}
