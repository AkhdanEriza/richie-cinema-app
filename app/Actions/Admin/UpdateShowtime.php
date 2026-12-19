<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Enums\BookingStatus;
use App\Exceptions\AdminRuleViolation;
use App\Exceptions\ShowtimeOverlapException;
use App\Models\Booking;
use App\Models\Film;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Pricing\PriceCalculator;
use App\Support\AuditDiff;
use App\Support\AuditLogger;
use App\Support\CatalogCache;
use App\Support\OptimisticLock;
use App\Support\ShowtimeAuditSnapshot;
use App\Support\ShowtimeOverlapChecker;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class UpdateShowtime
{
    public function __construct(
        private readonly PriceCalculator $priceCalculator,
        private readonly ShowtimeOverlapChecker $overlapChecker,
        private readonly AuditLogger $auditLogger,
        private readonly CatalogCache $catalogCache,
    ) {}

    public function handle(
        User $actor,
        Showtime $showtime,
        Studio $targetStudio,
        Film $targetFilm,
        CarbonImmutable $startsAtUtc,
        ?int $pricePerSeat,
        string $expectedUpdatedAt,
        Request $request,
    ): Showtime {
        return DB::transaction(function () use (
            $actor,
            $showtime,
            $targetStudio,
            $targetFilm,
            $startsAtUtc,
            $pricePerSeat,
            $expectedUpdatedAt,
            $request,
        ): Showtime {
            $studioIds = array_values(array_unique([$showtime->studio_id, $targetStudio->id]));
            sort($studioIds);

            $lockedStudios = Studio::query()
                ->whereIn('id', $studioIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $lockedTargetStudio = $lockedStudios->get($targetStudio->id);
            if (! $lockedTargetStudio instanceof Studio) {
                throw new InvalidArgumentException('Studio tujuan tidak ditemukan.');
            }

            $locked = Showtime::query()->whereKey($showtime->id)->lockForUpdate()->firstOrFail();

            OptimisticLock::assertFresh($locked, $expectedUpdatedAt);

            $startsAt = $startsAtUtc->utc();
            $scheduleChanged = $lockedTargetStudio->id !== $locked->studio_id
                || $targetFilm->id !== $locked->film_id
                || ! $startsAt->equalTo($locked->starts_at);

            if ($scheduleChanged) {
                if ($targetFilm->trashed()) {
                    throw new InvalidArgumentException('Film yang sudah dihapus tidak dapat dijadwalkan.');
                }

                $startsWibDate = $startsAt->setTimezone('Asia/Jakarta')->toDateString();
                if ($startsWibDate < $targetFilm->release_date->toDateString()) {
                    throw new InvalidArgumentException('Waktu mulai jadwal tidak boleh sebelum tanggal rilis film.');
                }

                $activeBookingsCount = Booking::query()
                    ->where('showtime_id', $locked->id)
                    ->whereIn('status', [
                        BookingStatus::PendingPayment->value,
                        BookingStatus::Paid->value,
                    ])
                    ->count();

                if ($activeBookingsCount > 0) {
                    throw AdminRuleViolation::showtimeHasActiveBookingsForScheduleChange($activeBookingsCount);
                }

                $endsAt = $startsAt->addMinutes($targetFilm->duration_minutes);

                $conflictingShowtime = $this->overlapChecker->findConflict(
                    $lockedTargetStudio->id,
                    $startsAt,
                    $endsAt,
                    $locked->id,
                );

                if ($conflictingShowtime !== null) {
                    throw ShowtimeOverlapException::forConflict($conflictingShowtime);
                }
            } else {
                // Keep existing ends_at on price-only edits so film duration changes never rewrite scheduled end times.
                $endsAt = $locked->ends_at;
            }

            $resolvedPrice = $pricePerSeat ?? $this->priceCalculator->calculate($lockedTargetStudio, $startsAt);
            $minPrice = (int) config('richie_cinema.price_min', 1000);
            $maxPrice = (int) config('richie_cinema.price_max', 1000000);

            if ($resolvedPrice < $minPrice || $resolvedPrice > $maxPrice) {
                throw new InvalidArgumentException(sprintf(
                    'Harga kursi harus berada di antara %d dan %d rupiah.',
                    $minPrice,
                    $maxPrice,
                ));
            }

            $before = ShowtimeAuditSnapshot::of($locked);
            $oldCinemaId = $locked->cinema_id;
            $oldFilmId = $locked->film_id;

            $locked->fill([
                'cinema_id' => $lockedTargetStudio->cinema_id,
                'studio_id' => $lockedTargetStudio->id,
                'film_id' => $targetFilm->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'price_per_seat' => $resolvedPrice,
            ]);
            $locked->updated_at = now();
            $locked->save();

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.showtime_updated',
                actor: $actor,
                subjectType: Showtime::class,
                subjectId: $locked->id,
                cinemaId: $locked->cinema_id,
                request: $request,
                metadata: AuditDiff::between($before, ShowtimeAuditSnapshot::of($locked)),
            );

            $this->catalogCache->invalidateAfterCommit([
                'home',
                "cinema:{$oldCinemaId}",
                "film:{$oldFilmId}",
                "cinema:{$locked->cinema_id}",
                "film:{$locked->film_id}",
            ]);

            return $locked;
        }, 3);
    }
}
