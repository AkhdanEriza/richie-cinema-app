<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Admin\GenerateShowtimes;
use Illuminate\Database\Seeder;

class ShowtimeSeeder extends Seeder
{
    public function run(GenerateShowtimes $generateShowtimes): void
    {
        $generateShowtimes->handle(7);
    }
}
