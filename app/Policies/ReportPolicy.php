<?php

declare(strict_types=1);

namespace App\Policies;

use App\Authorization\CinemaScope;
use App\Models\User;
use App\Policies\Concerns\ChecksAuthorizationScope;

final class ReportPolicy
{
    use ChecksAuthorizationScope;

    public function viewSales(User $user, ?CinemaScope $scope = null): bool
    {
        return $this->matchesOptionalScope($user, $scope);
    }

    public function exportSales(User $user, ?CinemaScope $scope = null): bool
    {
        return $this->matchesOptionalScope($user, $scope);
    }
}
