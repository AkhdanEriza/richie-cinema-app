<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Models\Cinema;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\CinemaAuditSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CreateCinema
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{slug: string, name: string, city: string, address: string, phone?: string|null}  $data
     */
    public function handle(User $actor, array $data, Request $request): Cinema
    {
        return DB::transaction(function () use ($actor, $data, $request): Cinema {
            $cinema = new Cinema([
                'slug' => $data['slug'],
                'name' => $data['name'],
                'city' => $data['city'],
                'address' => $data['address'],
                'phone' => $data['phone'] ?? null,
            ]);
            $cinema->save();

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.cinema_created',
                actor: $actor,
                subjectType: Cinema::class,
                subjectId: $cinema->id,
                cinemaId: $cinema->id,
                request: $request,
                metadata: ['after' => CinemaAuditSnapshot::of($cinema)],
            );

            return $cinema;
        });
    }
}
