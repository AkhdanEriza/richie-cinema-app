<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\Cinema;
use App\Models\User;
use App\Support\AuditDiff;
use App\Support\AuditLogger;
use App\Support\CinemaAuditSnapshot;
use App\Support\OptimisticLock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class UpdateCinema
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{name: string, address: string, phone?: string|null, city?: string, updated_at: string}  $data
     */
    public function handle(User $actor, Cinema $cinema, array $data, Request $request): Cinema
    {
        return DB::transaction(function () use ($actor, $cinema, $data, $request): Cinema {
            $locked = Cinema::query()->whereKey($cinema->id)->lockForUpdate()->firstOrFail();

            OptimisticLock::assertFresh($locked, $data['updated_at']);

            $before = CinemaAuditSnapshot::of($locked);

            $attributes = [
                'name' => $data['name'],
                'address' => $data['address'],
                'phone' => $data['phone'] ?? null,
            ];

            if ($actor->role === UserRole::SuperAdmin && isset($data['city'])) {
                $attributes['city'] = $data['city'];
            }

            $locked->fill($attributes);
            $locked->updated_at = now();
            $locked->save();

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.cinema_updated',
                actor: $actor,
                subjectType: Cinema::class,
                subjectId: $locked->id,
                cinemaId: $locked->id,
                request: $request,
                metadata: AuditDiff::between($before, CinemaAuditSnapshot::of($locked)),
            );

            return $locked;
        });
    }
}
