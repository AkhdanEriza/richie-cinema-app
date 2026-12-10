<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final class FilmPolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Model $film): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::SuperAdmin;
    }

    public function update(User $user, Model $film): bool
    {
        return $user->role === UserRole::SuperAdmin;
    }

    public function delete(User $user, Model $film): bool
    {
        return $user->role === UserRole::SuperAdmin;
    }

    public function restore(User $user, Model $film): bool
    {
        return $user->role === UserRole::SuperAdmin;
    }
}
