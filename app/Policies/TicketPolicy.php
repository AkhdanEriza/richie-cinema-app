<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Policies\Concerns\ChecksAuthorizationScope;
use Illuminate\Database\Eloquent\Model;

final class TicketPolicy
{
    use ChecksAuthorizationScope;

    public function view(User $user, Model $ticket): bool
    {
        if ($user->role === UserRole::SuperAdmin) {
            return true;
        }

        if ($user->role === UserRole::CinemaAdmin) {
            return $this->matchesModelCinema($user, $ticket);
        }

        return $user->role === UserRole::Customer && $this->isOwnedBy($user, $ticket);
    }

    public function renderQr(User $user, Model $ticket): bool
    {
        return $user->role === UserRole::Customer && $this->isOwnedBy($user, $ticket);
    }

    public function validate(User $user, Model $ticket): bool
    {
        return $user->role === UserRole::Validator && $this->matchesModelCinema($user, $ticket);
    }
}
