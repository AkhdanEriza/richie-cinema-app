<?php

declare(strict_types=1);

namespace App\Policies;

use App\Authorization\CinemaScope;
use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Policies\Concerns\ChecksAuthorizationScope;

final class AuditLogPolicy
{
    use ChecksAuthorizationScope;

    public function viewAny(User $user, ?CinemaScope $scope = null, ?AuditCategory $category = null): bool
    {
        if ($user->role === UserRole::SuperAdmin) {
            return true;
        }

        if ($user->role !== UserRole::CinemaAdmin) {
            return false;
        }

        if ($category !== null && $category !== AuditCategory::Data) {
            return false;
        }

        return $this->matchesOptionalScope($user, $scope);
    }

    public function view(User $user, AuditLog $auditLog): bool
    {
        if ($user->role === UserRole::SuperAdmin) {
            return true;
        }

        if ($user->role !== UserRole::CinemaAdmin) {
            return false;
        }

        return $auditLog->category === AuditCategory::Data
            && $auditLog->cinema_id !== null
            && $this->matchesAssignedCinema($user, $auditLog->cinema_id);
    }
}
