<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class AdminStaffResource extends JsonResource
{
    public function __construct(User $resource)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        $cinema = null;
        if ($user->relationLoaded('cinemaStaff') && $user->cinemaStaff !== null) {
            if ($user->cinemaStaff->relationLoaded('cinema') && $user->cinemaStaff->cinema !== null) {
                $cinema = [
                    'slug' => $user->cinemaStaff->cinema->slug,
                    'name' => $user->cinemaStaff->cinema->name,
                ];
            }
        }

        return [
            'ulid' => $user->ulid,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'role_label' => match ($user->role) {
                UserRole::SuperAdmin => 'Super Admin',
                UserRole::CinemaAdmin => 'Admin Bioskop',
                UserRole::Validator => 'Petugas Validasi',
                default => 'Customer',
            },
            'cinema' => $cinema,
            'has_password' => $user->hasUsablePassword(),
            'two_factor_enabled' => $user->hasEnabledTwoFactorAuthentication(),
            'is_locked' => $user->locked_at !== null,
            'locked_at' => $user->locked_at?->utc()->toIso8601String(),
            'created_at' => $user->created_at?->utc()->toIso8601String(),
            'updated_at' => $user->updated_at?->utc()->toIso8601String(),
        ];
    }
}
