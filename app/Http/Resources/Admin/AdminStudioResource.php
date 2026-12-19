<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Studio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Studio
 */
final class AdminStudioResource extends JsonResource
{
    public function __construct(Studio $resource)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Studio $studio */
        $studio = $this->resource;

        $payload = [
            'ulid' => $studio->ulid,
            'name' => $studio->name,
            'type' => $studio->type->value,
            'grid_rows' => $studio->grid_rows,
            'grid_cols' => $studio->grid_cols,
            'updated_at' => $studio->updated_at?->toIso8601String(),
        ];

        if ($studio->relationLoaded('cinema') && $studio->cinema !== null) {
            $payload['cinema'] = [
                'slug' => $studio->cinema->slug,
                'name' => $studio->cinema->name,
            ];
        }

        $attributes = $studio->getAttributes();

        foreach (['seats_count', 'enabled_seats_count', 'showtimes_count', 'upcoming_showtimes_count'] as $countKey) {
            if (array_key_exists($countKey, $attributes)) {
                $payload[$countKey] = (int) $attributes[$countKey];
            }
        }

        return $payload;
    }
}
