<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Policies\Concerns\ChecksAuthorizationScope;
use Illuminate\Database\Eloquent\Model;

final class PaymentAttemptPolicy
{
    use ChecksAuthorizationScope;

    public function create(User $user, Model $booking): bool
    {
        return $user->role === UserRole::Customer
            && $user->hasVerifiedEmail()
            && $this->isOwnedBy($user, $booking);
    }

    public function view(User $user, Model $paymentAttempt): bool
    {
        if ($user->role === UserRole::SuperAdmin) {
            return true;
        }

        if ($user->role === UserRole::CinemaAdmin) {
            return $this->matchesModelCinema($user, $paymentAttempt);
        }

        return $user->role === UserRole::Customer && $this->isOwnedBy($user, $paymentAttempt);
    }
}
