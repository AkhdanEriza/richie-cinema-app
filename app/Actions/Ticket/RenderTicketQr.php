<?php

declare(strict_types=1);

namespace App\Actions\Ticket;

use App\Contracts\QrRenderer;
use App\Contracts\TicketTokenSigner;
use App\Models\Ticket;

final class RenderTicketQr
{
    public const string QR_PREFIX = 'RC1.';

    public function __construct(
        private readonly TicketTokenSigner $tokenSigner,
        private readonly QrRenderer $qrRenderer,
    ) {}

    public function handle(Ticket $ticket): string
    {
        $payload = self::QR_PREFIX.$this->tokenSigner->sign($ticket->ulid);

        return $this->qrRenderer->renderSvg($payload);
    }
}
