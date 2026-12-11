<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Exceptions\ShowtimeOverlapException;
use App\Models\Film;
use App\Models\Showtime;
use App\Models\Studio;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

final class GenerateShowtimes
{
    /**
     * @var list<string>
     */
    public const array WEEKDAY_SLOTS_WIB = ['13:00', '16:00', '19:00', '22:00'];

    /**
     * @var list<string>
     */
    public const array WEEKEND_SLOTS_WIB = ['10:00', '13:00', '16:00', '19:00', '22:00'];

    public function __construct(
        private readonly CreateShowtime $createShowtime,
    ) {}

    /**
     * @return array{created: int, skipped_existing: int, skipped_past: int}
     */
    public function handle(int $days = 7, ?CarbonImmutable $referenceNowUtc = null): array
    {
        if ($days < 1) {
            throw new InvalidArgumentException('Jumlah hari minimal 1.');
        }

        $nowUtc = ($referenceNowUtc ?? now()->utc())->utc();
        $todayWib = $nowUtc->setTimezone('Asia/Jakarta')->startOfDay();

        $studios = Studio::query()
            ->whereHas('cinema', static function ($query): void {
                $query->where('is_enabled', true);
            })
            ->orderBy('cinema_id')
            ->orderBy('id')
            ->get();

        $films = Film::query()
            ->whereDate('release_date', '<=', $todayWib->toDateString())
            ->where('duration_minutes', '<=', 150)
            ->orderBy('id')
            ->get();

        if ($studios->isEmpty() || $films->isEmpty()) {
            return [
                'created' => 0,
                'skipped_existing' => 0,
                'skipped_past' => 0,
            ];
        }

        $rangeStartUtc = $todayWib->utc();
        $rangeEndUtc = $todayWib->addDays($days)->utc();

        $existingSlots = [];
        Showtime::query()
            ->select(['studio_id', 'starts_at'])
            ->where('starts_at', '>=', $rangeStartUtc)
            ->where('starts_at', '<', $rangeEndUtc)
            ->get()
            ->each(function (Showtime $showtime) use (&$existingSlots): void {
                $existingSlots[$showtime->studio_id][$showtime->starts_at->utc()->format('Y-m-d H:i:s')] = true;
            });

        $filmCount = $films->count();
        $created = 0;
        $skippedExisting = 0;
        $skippedPast = 0;

        for ($dayIndex = 0; $dayIndex < $days; $dayIndex++) {
            $dayWib = $todayWib->addDays($dayIndex);
            $slots = $dayWib->isWeekend() ? self::WEEKEND_SLOTS_WIB : self::WEEKDAY_SLOTS_WIB;

            foreach ($studios as $studioIndex => $studio) {
                foreach ($slots as $slotIndex => $slot) {
                    $startsAtUtc = $dayWib->setTimeFromTimeString($slot)->utc();

                    if ($startsAtUtc->lessThanOrEqualTo($nowUtc)) {
                        $skippedPast++;

                        continue;
                    }

                    $slotKey = $startsAtUtc->format('Y-m-d H:i:s');
                    if (isset($existingSlots[$studio->id][$slotKey])) {
                        $skippedExisting++;

                        continue;
                    }

                    $filmIndex = ($studioIndex * 3 + $dayIndex * 2 + $slotIndex) % $filmCount;
                    /** @var Film $film */
                    $film = $films->get($filmIndex);

                    try {
                        $this->createShowtime->handle($studio, $film, $startsAtUtc);
                        $existingSlots[$studio->id][$slotKey] = true;
                        $created++;
                    } catch (ShowtimeOverlapException) {
                        $skippedExisting++;
                    }
                }
            }
        }

        return [
            'created' => $created,
            'skipped_existing' => $skippedExisting,
            'skipped_past' => $skippedPast,
        ];
    }
}
