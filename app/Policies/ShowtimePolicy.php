<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Policies\Concerns\ChecksAuthorizationScope;
use Illuminate\Database\Eloquent\Model;

final class ShowtimePolicy
{
    use ChecksAuthorizationScope;

    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::SuperAdmin || $this->isCinemaAdminWithScope($user);
    }

    public function view(?User $user, Model $showtime): bool
    {
        return true;
    }

    public function create(User $user, ?int $cinemaId = null): bool
    {
        return $this->matchesOptionalCinemaId($user, $cinemaId);
    }

    public function update(User $user, Model $showtime): bool
    {
        return $user->role === UserRole::SuperAdmin
            || ($user->role === UserRole::CinemaAdmin && $this->matchesModelCinema($user, $showtime));
    }

    public function delete(User $user, Model $showtime): bool
    {
        return $this->update($user, $showtime);
    }
}
