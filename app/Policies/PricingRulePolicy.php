<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Policies\Concerns\ChecksAuthorizationScope;
use Illuminate\Database\Eloquent\Model;

final class PricingRulePolicy
{
    use ChecksAuthorizationScope;

    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::SuperAdmin || $this->isCinemaAdminWithScope($user);
    }

    public function update(User $user, Model $pricingRule): bool
    {
        return $user->role === UserRole::SuperAdmin
            || ($user->role === UserRole::CinemaAdmin && $this->matchesModelCinema($user, $pricingRule));
    }
}
