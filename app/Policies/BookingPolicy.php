<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Policies\Concerns\ChecksAuthorizationScope;
use Illuminate\Database\Eloquent\Model;

final class BookingPolicy
{
    use ChecksAuthorizationScope;

    public function viewAny(User $user): bool
    {
        if ($user->role === UserRole::SuperAdmin) {
            return true;
        }

        return $this->isCinemaAdminWithScope($user);
    }

    public function viewAnyOwn(User $user): bool
    {
        return $user->role === UserRole::Customer;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Customer && $user->hasVerifiedEmail();
    }

    public function view(User $user, Model $booking): bool
    {
        if ($user->role === UserRole::SuperAdmin) {
            return true;
        }

        if ($user->role === UserRole::CinemaAdmin) {
            return $this->matchesModelCinema($user, $booking);
        }

        return $user->role === UserRole::Customer && $this->isOwnedBy($user, $booking);
    }

    public function cancel(User $user, Model $booking): bool
    {
        return $user->role === UserRole::Customer && $this->isOwnedBy($user, $booking);
    }
}
