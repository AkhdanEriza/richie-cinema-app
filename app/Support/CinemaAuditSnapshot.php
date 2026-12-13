<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Cinema;

final class CinemaAuditSnapshot
{
    /**
     * @return array<string, mixed>
     */
    public static function of(Cinema $cinema): array
    {
        return [
            'cinema_name' => $cinema->name,
            'slug' => $cinema->slug,
            'city' => $cinema->city,
            'address' => $cinema->address,
            'phone' => $cinema->phone,
            'is_enabled' => $cinema->is_enabled,
        ];
    }
}
