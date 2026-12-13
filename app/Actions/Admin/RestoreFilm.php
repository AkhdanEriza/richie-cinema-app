<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Models\Film;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class RestoreFilm
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(User $actor, Film $film, Request $request): void
    {
        DB::transaction(function () use ($actor, $film, $request): void {
            $locked = Film::onlyTrashed()->whereKey($film->id)->lockForUpdate()->firstOrFail();

            $locked->restore();

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.film_restored',
                actor: $actor,
                subjectType: Film::class,
                subjectId: $locked->id,
                request: $request,
                metadata: ['slug' => $locked->slug],
            );
        });
    }
}
