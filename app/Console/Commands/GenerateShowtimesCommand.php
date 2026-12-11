<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Admin\GenerateShowtimes;
use Illuminate\Console\Command;

class GenerateShowtimesCommand extends Command
{
    protected $signature = 'richie:generate-showtimes {--days=7 : Jumlah hari ke depan yang akan diisi jadwal}';

    protected $description = 'Membuat jadwal tayang secara deterministik dan idempoten untuk N hari ke depan';

    public function handle(GenerateShowtimes $generateShowtimes): int
    {
        $rawDays = $this->option('days');
        $maxDays = (int) config('richie_cinema.showtime_max_days_ahead', 90);

        if (! is_scalar($rawDays) || preg_match('/^\d+$/', (string) $rawDays) !== 1) {
            $this->error('Nilai --days harus berupa bilangan bulat positif.');

            return self::FAILURE;
        }

        $days = (int) $rawDays;

        if ($days < 1 || $days > $maxDays) {
            $this->error(sprintf('Nilai --days harus antara 1 dan %d.', $maxDays));

            return self::FAILURE;
        }

        $summary = $generateShowtimes->handle($days);

        $this->info(sprintf(
            'Jadwal selesai diproses: %d dibuat, %d sudah ada, %d slot lampau dilewati.',
            $summary['created'],
            $summary['skipped_existing'],
            $summary['skipped_past'],
        ));

        return self::SUCCESS;
    }
}
