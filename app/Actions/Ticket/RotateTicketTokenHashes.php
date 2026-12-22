<?php

declare(strict_types=1);

namespace App\Actions\Ticket;

use App\Contracts\TicketTokenSigner;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class RotateTicketTokenHashes
{
    public function __construct(
        private readonly TicketTokenSigner $tokenSigner,
    ) {}

    public function handle(int $chunkSize = 200): int
    {
        $rotated = 0;

        Ticket::query()
            ->where('status', TicketStatus::Valid->value)
            ->select(['id', 'ulid'])
            ->orderBy('id')
            ->chunkById($chunkSize, function (Collection $tickets) use (&$rotated): void {
                $now = CarbonImmutable::now('UTC');

                $rotated += DB::transaction(function () use ($tickets, $now): int {
                    $updated = 0;

                    foreach ($tickets as $ticket) {
                        $updated += DB::table('tickets')
                            ->where('id', $ticket->id)
                            ->where('status', TicketStatus::Valid->value)
                            ->update([
                                'token_hash' => $this->tokenSigner->hash($ticket->ulid),
                                'updated_at' => $now,
                            ]);
                    }

                    return $updated;
                }, 3);
            }, column: 'id');

        return $rotated;
    }
}
