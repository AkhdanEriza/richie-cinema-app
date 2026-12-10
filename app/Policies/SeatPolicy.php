<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Policies\Concerns\ChecksAuthorizationScope;
use Illuminate\Database\Eloquent\Model;

final class SeatPolicy
{
    use ChecksAuthorizationScope;

    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::SuperAdmin || $this->isCinemaAdminWithScope($user);
    }

    public function view(User $user, Model $seat): bool
    {
        return $user->role === UserRole::SuperAdmin
            || ($user->role === UserRole::CinemaAdmin && $this->matchesModelCinema($user, $seat));
    }

    public function create(User $user, ?int $cinemaId = null): bool
    {
        return $this->matchesOptionalCinemaId($user, $cinemaId);
    }

    public function update(User $user, Model $seat): bool
    {
        return $this->view($user, $seat);
    }

    public function delete(User $user, Model $seat): bool
    {
        return $this->view($user, $seat);
    }
}
