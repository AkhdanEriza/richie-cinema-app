<?php

declare(strict_types=1);

namespace App\Support;

use App\Authorization\CinemaScope;
use App\Enums\UserRole;
use App\Models\Cinema;
use App\Models\User;

final class AdminPageContext
{
    /**
     * @return array{
     *     role_label: string,
     *     cinema_name: string|null,
     *     can_manage_films: bool,
     *     can_manage_cinemas: bool,
     * }
     */
    public function forUser(User $user): array
    {
        $scope = CinemaScope::for($user);
        $cinemaId = $scope->cinemaId();
        $cinemaName = $cinemaId !== null
            ? Cinema::query()->whereKey($cinemaId)->value('name')
            : null;

        $isSuperAdmin = $user->role === UserRole::SuperAdmin;

        return [
            'role_label' => $isSuperAdmin ? 'Super Admin' : 'Admin Bioskop',
            'cinema_name' => is_string($cinemaName) ? $cinemaName : null,
            'can_manage_films' => $isSuperAdmin,
            'can_manage_cinemas' => $isSuperAdmin,
        ];
    }
}
