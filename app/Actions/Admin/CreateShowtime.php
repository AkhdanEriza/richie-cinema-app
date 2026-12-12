<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Exceptions\ShowtimeOverlapException;
use App\Models\Film;
use App\Models\Showtime;
use App\Models\Studio;
use App\Pricing\PriceCalculator;
use App\Support\ShowtimeOverlapChecker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class CreateShowtime
{
    public function __construct(
        private readonly PriceCalculator $priceCalculator,
        private readonly ShowtimeOverlapChecker $overlapChecker,
    ) {}

    public function handle(
        Studio $studio,
        Film $film,
        CarbonImmutable $startsAtUtc,
        ?int $pricePerSeat = null,
    ): Showtime {
        if ($film->trashed()) {
            throw new InvalidArgumentException('Film yang sudah dihapus tidak dapat dijadwalkan.');
        }

        $startsAt = $startsAtUtc->utc();
        $endsAt = $startsAt->addMinutes($film->duration_minutes);

        $startsWibDate = $startsAt->setTimezone('Asia/Jakarta')->toDateString();
        if ($startsWibDate < $film->release_date->toDateString()) {
            throw new InvalidArgumentException('Waktu mulai jadwal tidak boleh sebelum tanggal rilis film.');
        }

        $resolvedPrice = $pricePerSeat ?? $this->priceCalculator->calculate($studio, $startsAt);
        $minPrice = (int) config('richie_cinema.price_min', 1000);
        $maxPrice = (int) config('richie_cinema.price_max', 1000000);

        if ($resolvedPrice < $minPrice || $resolvedPrice > $maxPrice) {
            throw new InvalidArgumentException(sprintf(
                'Harga kursi harus berada di antara %d dan %d rupiah.',
                $minPrice,
                $maxPrice,
            ));
        }

        return DB::transaction(function () use ($studio, $film, $startsAt, $endsAt, $resolvedPrice): Showtime {
            $lockedStudio = Studio::query()
                ->whereKey($studio->id)
                ->lockForUpdate()
                ->firstOrFail();

            $conflictingShowtime = $this->overlapChecker->findConflict(
                $lockedStudio->id,
                $startsAt,
                $endsAt,
            );

            if ($conflictingShowtime !== null) {
                throw ShowtimeOverlapException::forConflict($conflictingShowtime);
            }

            $showtime = new Showtime([
                'cinema_id' => $lockedStudio->cinema_id,
                'studio_id' => $lockedStudio->id,
                'film_id' => $film->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'price_per_seat' => $resolvedPrice,
            ]);
            $showtime->save();

            return $showtime;
        }, 3);
    }
}
