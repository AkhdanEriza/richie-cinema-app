<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Showtime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Showtime
 */
final class AdminShowtimeResource extends JsonResource
{
    public function __construct(Showtime $resource)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Showtime $showtime */
        $showtime = $this->resource;

        $payload = [
            'ulid' => $showtime->ulid,
            'starts_at' => $showtime->starts_at->utc()->toIso8601String(),
            'ends_at' => $showtime->ends_at->utc()->toIso8601String(),
            'starts_at_wib' => $showtime->starts_at->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
            'price_per_seat' => $showtime->price_per_seat,
            'updated_at' => $showtime->updated_at?->toIso8601String(),
        ];

        if ($showtime->relationLoaded('cinema') && $showtime->cinema !== null) {
            $payload['cinema'] = [
                'slug' => $showtime->cinema->slug,
                'name' => $showtime->cinema->name,
            ];
        }

        if ($showtime->relationLoaded('studio') && $showtime->studio !== null) {
            $payload['studio'] = [
                'ulid' => $showtime->studio->ulid,
                'name' => $showtime->studio->name,
                'type' => $showtime->studio->type->value,
            ];
        }

        if ($showtime->relationLoaded('film') && $showtime->film !== null) {
            $payload['film'] = [
                'slug' => $showtime->film->slug,
                'title' => $showtime->film->title,
                'duration_minutes' => $showtime->film->duration_minutes,
                'age_rating' => $showtime->film->age_rating->value,
                'is_deleted' => $showtime->film->trashed(),
            ];
        }

        $attributes = $showtime->getAttributes();
        if (array_key_exists('active_bookings_count', $attributes)) {
            $payload['active_bookings_count'] = (int) $attributes['active_bookings_count'];
        }

        return $payload;
    }
}
