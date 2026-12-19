<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Enums\StudioType;
use App\Exceptions\AdminRuleViolation;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Support\AuditDiff;
use App\Support\AuditLogger;
use App\Support\OptimisticLock;
use App\Support\StudioAuditSnapshot;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateStudio
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{name: string, type: string, grid_rows: int, grid_cols: int, updated_at: string}  $data
     */
    public function handle(User $actor, Studio $studio, array $data, Request $request): Studio
    {
        return DB::transaction(function () use ($actor, $studio, $data, $request): Studio {
            $locked = Studio::query()->whereKey($studio->id)->lockForUpdate()->firstOrFail();

            OptimisticLock::assertFresh($locked, $data['updated_at']);

            $newType = StudioType::from($data['type']);

            if ($newType !== $locked->type) {
                $showtimesCount = Showtime::withTrashed()->where('studio_id', $locked->id)->count();

                if ($showtimesCount > 0) {
                    throw AdminRuleViolation::studioTypeLockedByShowtimes($showtimesCount);
                }
            }

            /** @var object{max_row: int|string|null, max_col: int|string|null}|null $bounds */
            $bounds = Seat::query()
                ->where('studio_id', $locked->id)
                ->selectRaw('MAX(grid_row) as max_row, MAX(grid_col) as max_col')
                ->first();

            $maxRow = $bounds !== null && $bounds->max_row !== null ? (int) $bounds->max_row : 0;
            $maxCol = $bounds !== null && $bounds->max_col !== null ? (int) $bounds->max_col : 0;

            if ($maxRow > $data['grid_rows'] || $maxCol > $data['grid_cols']) {
                throw AdminRuleViolation::studioGridTooSmallForSeats($maxRow, $maxCol);
            }

            $before = StudioAuditSnapshot::of($locked);

            try {
                $locked->fill([
                    'name' => $data['name'],
                    'type' => $newType,
                    'grid_rows' => $data['grid_rows'],
                    'grid_cols' => $data['grid_cols'],
                ]);
                $locked->updated_at = now();
                $locked->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'name' => __('validation.unique', ['attribute' => __('validation.attributes.name')]),
                ]);
            }

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.studio_updated',
                actor: $actor,
                subjectType: Studio::class,
                subjectId: $locked->id,
                cinemaId: $locked->cinema_id,
                request: $request,
                metadata: AuditDiff::between($before, StudioAuditSnapshot::of($locked)),
            );

            return $locked;
        }, 3);
    }
}
