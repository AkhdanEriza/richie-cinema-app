<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Exceptions\AdminRuleViolation;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\StudioAuditSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DeleteStudio
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(User $actor, Studio $studio, Request $request): void
    {
        DB::transaction(function () use ($actor, $studio, $request): void {
            $locked = Studio::query()->whereKey($studio->id)->lockForUpdate()->firstOrFail();

            $showtimesCount = Showtime::withTrashed()->where('studio_id', $locked->id)->count();

            if ($showtimesCount > 0) {
                throw AdminRuleViolation::studioHasShowtimes($showtimesCount);
            }

            $before = StudioAuditSnapshot::of($locked);
            $studioId = $locked->id;
            $cinemaId = $locked->cinema_id;

            $locked->delete();

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.studio_deleted',
                actor: $actor,
                subjectType: Studio::class,
                subjectId: $studioId,
                cinemaId: $cinemaId,
                request: $request,
                metadata: ['before' => $before],
            );
        }, 3);
    }
}
