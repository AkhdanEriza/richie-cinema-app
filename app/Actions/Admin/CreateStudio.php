<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Enums\StudioType;
use App\Models\Cinema;
use App\Models\Studio;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\StudioAuditSnapshot;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateStudio
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{name: string, type: string, grid_rows: int, grid_cols: int}  $data
     */
    public function handle(User $actor, Cinema $cinema, array $data, Request $request): Studio
    {
        return DB::transaction(function () use ($actor, $cinema, $data, $request): Studio {
            try {
                $studio = new Studio([
                    'cinema_id' => $cinema->id,
                    'name' => $data['name'],
                    'type' => StudioType::from($data['type']),
                    'grid_rows' => $data['grid_rows'],
                    'grid_cols' => $data['grid_cols'],
                ]);
                $studio->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'name' => __('validation.unique', ['attribute' => __('validation.attributes.name')]),
                ]);
            }

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.studio_created',
                actor: $actor,
                subjectType: Studio::class,
                subjectId: $studio->id,
                cinemaId: $studio->cinema_id,
                request: $request,
                metadata: ['after' => StudioAuditSnapshot::of($studio)],
            );

            return $studio;
        }, 3);
    }
}
