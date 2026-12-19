<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Exceptions\AdminRuleViolation;
use App\Models\BookingSeat;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\OptimisticLock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class UpdateStudioLayout
{
    private const int TEMP_GRID_ROW_OFFSET = 10000;

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     seats: list<array{row_label: string, number: int, grid_row: int, grid_col: int, is_enabled?: bool}>,
     *     updated_at: string,
     * }  $data
     */
    public function handle(User $actor, Studio $studio, array $data, Request $request): Studio
    {
        return DB::transaction(function () use ($actor, $studio, $data, $request): Studio {
            $locked = Studio::query()->whereKey($studio->id)->lockForUpdate()->firstOrFail();

            OptimisticLock::assertFresh($locked, $data['updated_at']);

            $existingSeats = Seat::query()
                ->where('studio_id', $locked->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var array<string, Seat> $existingByLabel */
            $existingByLabel = [];
            foreach ($existingSeats as $seat) {
                $existingByLabel[$seat->row_label.$seat->number] = $seat;
            }

            /** @var array<string, array{row_label: string, number: int, grid_row: int, grid_col: int, is_enabled: bool}> $incomingByLabel */
            $incomingByLabel = [];
            foreach ($data['seats'] as $item) {
                $label = $item['row_label'].$item['number'];
                $incomingByLabel[$label] = [
                    'row_label' => $item['row_label'],
                    'number' => $item['number'],
                    'grid_row' => $item['grid_row'],
                    'grid_col' => $item['grid_col'],
                    'is_enabled' => $item['is_enabled'] ?? true,
                ];
            }

            /** @var array<string, Seat> $removed */
            $removed = array_diff_key($existingByLabel, $incomingByLabel);
            /** @var array<string, array{row_label: string, number: int, grid_row: int, grid_col: int, is_enabled: bool}> $added */
            $added = array_diff_key($incomingByLabel, $existingByLabel);

            /** @var list<array{seat: Seat, grid_row: int, grid_col: int, is_enabled: bool}> $moved */
            $moved = [];
            /** @var list<array{seat: Seat, is_enabled: bool}> $toggled */
            $toggled = [];
            /** @var array<int, string> $disablingLabelsById */
            $disablingLabelsById = [];
            /** @var list<string> $disabledLabels */
            $disabledLabels = [];
            /** @var list<string> $enabledLabels */
            $enabledLabels = [];
            /** @var array<int, true> $movedIds */
            $movedIds = [];

            foreach ($incomingByLabel as $label => $incoming) {
                if (! isset($existingByLabel[$label])) {
                    continue;
                }

                $existing = $existingByLabel[$label];
                $positionChanged = $existing->grid_row !== $incoming['grid_row']
                    || $existing->grid_col !== $incoming['grid_col'];
                $enabledChanged = $existing->is_enabled !== $incoming['is_enabled'];

                if ($positionChanged) {
                    $moved[] = [
                        'seat' => $existing,
                        'grid_row' => $incoming['grid_row'],
                        'grid_col' => $incoming['grid_col'],
                        'is_enabled' => $incoming['is_enabled'],
                    ];
                    $movedIds[$existing->id] = true;
                }

                if ($enabledChanged) {
                    $toggled[] = [
                        'seat' => $existing,
                        'is_enabled' => $incoming['is_enabled'],
                    ];

                    if (! $incoming['is_enabled']) {
                        $disablingLabelsById[$existing->id] = $label;
                        $disabledLabels[] = $label;
                    } else {
                        $enabledLabels[] = $label;
                    }
                }
            }

            $now = now()->utc();
            $hasStructuralChange = $added !== [] || $removed !== [] || $moved !== [];

            if ($hasStructuralChange) {
                $upcomingShowtimes = Showtime::query()
                    ->where('studio_id', $locked->id)
                    ->where('starts_at', '>=', $now)
                    ->count();

                if ($upcomingShowtimes > 0) {
                    throw AdminRuleViolation::studioHasUpcomingShowtimes($upcomingShowtimes);
                }

                if ($removed !== []) {
                    $removedIds = array_map(static fn (Seat $seat): int => $seat->id, array_values($removed));
                    $referencedSeatIds = BookingSeat::query()
                        ->whereIn('seat_id', $removedIds)
                        ->distinct()
                        ->pluck('seat_id')
                        ->all();

                    if ($referencedSeatIds !== []) {
                        $referencedLabels = [];
                        foreach ($removed as $label => $seat) {
                            if (in_array($seat->id, $referencedSeatIds, true)) {
                                $referencedLabels[] = $label;
                            }
                        }
                        sort($referencedLabels);

                        throw AdminRuleViolation::seatsReferencedByBookings($referencedLabels);
                    }
                }
            }

            if ($disablingLabelsById !== []) {
                $activeClaimSeatIds = BookingSeat::query()
                    ->whereIn('seat_id', array_keys($disablingLabelsById))
                    ->where('is_active', 1)
                    ->where(static function (Builder $query) use ($now): void {
                        $query->whereNull('expires_at')->orWhere('expires_at', '>', $now);
                    })
                    ->whereHas('showtime', static function (Builder $showtime) use ($now): void {
                        $showtime->where('ends_at', '>=', $now);
                    })
                    ->distinct()
                    ->pluck('seat_id')
                    ->all();

                if ($activeClaimSeatIds !== []) {
                    $blockedLabels = [];
                    foreach ($activeClaimSeatIds as $seatId) {
                        if (isset($disablingLabelsById[$seatId])) {
                            $blockedLabels[] = $disablingLabelsById[$seatId];
                        }
                    }
                    sort($blockedLabels);

                    throw AdminRuleViolation::seatsHaveActiveClaims($blockedLabels);
                }
            }

            if ($removed !== []) {
                Seat::query()
                    ->whereIn('id', array_map(static fn (Seat $seat): int => $seat->id, array_values($removed)))
                    ->delete();
            }

            if ($moved !== []) {
                // Park moved seats outside valid grid bounds first to prevent unique (studio_id, grid_row, grid_col) collisions on swaps.
                foreach ($moved as $index => $entry) {
                    $entry['seat']->grid_row = self::TEMP_GRID_ROW_OFFSET + $index;
                    $entry['seat']->grid_col = 1;
                    $entry['seat']->save();
                }

                foreach ($moved as $entry) {
                    $entry['seat']->grid_row = $entry['grid_row'];
                    $entry['seat']->grid_col = $entry['grid_col'];
                    $entry['seat']->is_enabled = $entry['is_enabled'];
                    $entry['seat']->save();
                }
            }

            foreach ($toggled as $entry) {
                if (isset($movedIds[$entry['seat']->id])) {
                    continue;
                }

                $entry['seat']->is_enabled = $entry['is_enabled'];
                $entry['seat']->save();
            }

            if ($added !== []) {
                $insertRows = [];
                foreach ($added as $item) {
                    $insertRows[] = [
                        'studio_id' => $locked->id,
                        'row_label' => $item['row_label'],
                        'number' => $item['number'],
                        'grid_row' => $item['grid_row'],
                        'grid_col' => $item['grid_col'],
                        'is_enabled' => $item['is_enabled'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                Seat::query()->insert($insertRows);
            }

            $locked->updated_at = $now;
            $locked->save();

            sort($disabledLabels);
            sort($enabledLabels);

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.seat_layout_updated',
                actor: $actor,
                subjectType: Studio::class,
                subjectId: $locked->id,
                cinemaId: $locked->cinema_id,
                request: $request,
                metadata: [
                    'studio_ulid' => $locked->ulid,
                    'total_seats' => count($incomingByLabel),
                    'added_count' => count($added),
                    'removed_count' => count($removed),
                    'moved_count' => count($moved),
                    'disabled_labels' => $disabledLabels,
                    'enabled_labels' => $enabledLabels,
                ],
            );

            return $locked;
        }, 3);
    }
}
