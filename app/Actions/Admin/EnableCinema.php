<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Models\Cinema;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class EnableCinema
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(User $actor, Cinema $cinema, Request $request): void
    {
        DB::transaction(function () use ($actor, $cinema, $request): void {
            $locked = Cinema::query()->whereKey($cinema->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_enabled) {
                return;
            }

            $locked->forceFill(['is_enabled' => true])->save();

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.cinema_enabled',
                actor: $actor,
                subjectType: Cinema::class,
                subjectId: $locked->id,
                cinemaId: $locked->id,
                request: $request,
                metadata: ['slug' => $locked->slug],
            );
        });
    }
}
