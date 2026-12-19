<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('richie:expire-bookings')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('richie:generate-showtimes --days=7')
    ->timezone('Asia/Jakarta')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->when(static fn (): bool => (bool) config('richie_cinema.demo_rolling_showtimes'));
