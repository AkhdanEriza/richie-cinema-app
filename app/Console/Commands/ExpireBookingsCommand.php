<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Booking\ExpireBookings;
use Illuminate\Console\Command;

class ExpireBookingsCommand extends Command
{
    protected $signature = 'richie:expire-bookings';

    protected $description = 'Mengeksekusi kedaluwarsa pesanan menunggu pembayaran dan percobaan pembayaran yang melewati batas waktu';

    public function handle(ExpireBookings $expireBookings): int
    {
        $summary = $expireBookings->handle();

        $this->info(sprintf(
            'Kedaluwarsa selesai diproses: %d pesanan, %d percobaan pembayaran, %d gagal.',
            $summary['expired_bookings'],
            $summary['expired_attempts'],
            $summary['failed'],
        ));

        return $summary['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
