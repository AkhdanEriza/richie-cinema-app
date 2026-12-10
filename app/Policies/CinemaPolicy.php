<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Policies\Concerns\ChecksAuthorizationScope;
use Illuminate\Database\Eloquent\Model;

final class CinemaPolicy
{
    use ChecksAuthorizationScope;

    public function view(?User $user, Model $cinema): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::SuperAdmin;
    }

    public function update(User $user, Model $cinema): bool
    {
        if ($user->role === UserRole::SuperAdmin) {
            return true;
        }

        return $user->role === UserRole::CinemaAdmin
            && $this->matchesModelCinema($user, $cinema, 'id');
    }

    public function disable(User $user, Model $cinema): bool
    {
        return $user->role === UserRole::SuperAdmin;
    }
}
