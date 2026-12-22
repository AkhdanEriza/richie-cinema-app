<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Ticket\RotateTicketTokenHashes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RotateTicketKeyCommand extends Command
{
    protected $signature = 'richie:rotate-ticket-key {--chunk=200 : Jumlah tiket per transaksi}';

    protected $description = 'Menerbitkan ulang hash token seluruh tiket berstatus valid memakai TICKET_TOKEN_KEY aktif';

    public function handle(RotateTicketTokenHashes $rotateTicketTokenHashes): int
    {
        $rawChunk = $this->option('chunk');
        $chunkSize = filter_var($rawChunk, FILTER_VALIDATE_INT);

        if (! is_int($chunkSize) || $chunkSize < 1 || $chunkSize > 1000) {
            $this->error('Nilai --chunk harus bilangan bulat antara 1 sampai 1000.');

            return self::FAILURE;
        }

        $rotatedCount = $rotateTicketTokenHashes->handle($chunkSize);

        Log::info('ticket.token_key_rotated', [
            'rotated_count' => $rotatedCount,
        ]);

        $this->info("Rotasi hash token selesai: {$rotatedCount} tiket valid diperbarui.");

        return self::SUCCESS;
    }
}
