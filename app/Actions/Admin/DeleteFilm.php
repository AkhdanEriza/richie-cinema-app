<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Exceptions\AdminRuleViolation;
use App\Models\Film;
use App\Models\Showtime;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DeleteFilm
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(User $actor, Film $film, Request $request): void
    {
        DB::transaction(function () use ($actor, $film, $request): void {
            $locked = Film::query()->whereKey($film->id)->lockForUpdate()->firstOrFail();

            $upcoming = Showtime::query()
                ->where('film_id', $locked->id)
                ->where('starts_at', '>=', now())
                ->count();

            if ($upcoming > 0) {
                throw AdminRuleViolation::filmHasUpcomingShowtimes($upcoming);
            }

            $locked->delete();

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.film_deleted',
                actor: $actor,
                subjectType: Film::class,
                subjectId: $locked->id,
                request: $request,
                metadata: ['slug' => $locked->slug],
            );
        });
    }
}
