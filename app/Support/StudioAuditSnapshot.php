<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Studio;

final class StudioAuditSnapshot
{
    /**
     * @return array<string, mixed>
     */
    public static function of(Studio $studio): array
    {
        return [
            'ulid' => $studio->ulid,
            'cinema_id' => $studio->cinema_id,
            'name' => $studio->name,
            'type' => $studio->type->value,
            'grid_rows' => $studio->grid_rows,
            'grid_cols' => $studio->grid_cols,
        ];
    }
}
