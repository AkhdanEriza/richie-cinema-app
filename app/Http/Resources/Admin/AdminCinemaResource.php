<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Cinema;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Cinema
 */
final class AdminCinemaResource extends JsonResource
{
    public function __construct(Cinema $resource)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Cinema $cinema */
        $cinema = $this->resource;

        $payload = [
            'slug' => $cinema->slug,
            'name' => $cinema->name,
            'city' => $cinema->city,
            'address' => $cinema->address,
            'phone' => $cinema->phone,
            'is_enabled' => $cinema->is_enabled,
            'updated_at' => $cinema->updated_at?->toIso8601String(),
        ];

        $attributes = $cinema->getAttributes();

        if (array_key_exists('studios_count', $attributes)) {
            $payload['studios_count'] = (int) $attributes['studios_count'];
        }

        return $payload;
    }
}
