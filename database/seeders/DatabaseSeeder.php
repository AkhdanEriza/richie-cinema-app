<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            GenreSeeder::class,
            FilmSeeder::class,
            CinemaSeeder::class,
            ShowtimeSeeder::class,
        ]);

        if (app()->environment(['local', 'testing']) || config('richie_cinema.demo.mode') === true) {
            $this->call(DemoCustomerSeeder::class);
        }

        if (app()->environment(['local', 'testing'])) {
            $this->call(DemoStaffSeeder::class);
        }

        if (app()->environment('local') || (config('richie_cinema.demo.mode') === true && ! app()->runningUnitTests())) {
            $this->call(DemoHistorySeeder::class);
        }
    }
}
