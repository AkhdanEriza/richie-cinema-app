<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Policies\Concerns\ChecksAuthorizationScope;

final class TicketValidationPolicy
{
    use ChecksAuthorizationScope;

    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::SuperAdmin
            || $this->isCinemaAdminWithScope($user)
            || $this->isValidatorWithScope($user);
    }
}
