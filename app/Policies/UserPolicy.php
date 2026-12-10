<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

final class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::SuperAdmin;
    }

    public function view(User $user, User $target): bool
    {
        return $user->role === UserRole::SuperAdmin;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::SuperAdmin;
    }

    public function update(User $user, User $target): bool
    {
        return $user->role === UserRole::SuperAdmin
            && $this->isDistinctPersistedUser($user, $target);
    }

    public function lock(User $user, User $target): bool
    {
        return $user->role === UserRole::SuperAdmin
            && $this->isDistinctPersistedUser($user, $target)
            && ! $this->isLastActiveSuperAdmin($target);
    }

    public function changeRole(User $user, User $target): bool
    {
        return $user->role === UserRole::SuperAdmin
            && $this->isDistinctPersistedUser($user, $target)
            && ! $this->isLastActiveSuperAdmin($target);
    }

    public function resetTwoFactor(User $user, User $target): bool
    {
        return $user->role === UserRole::SuperAdmin
            && $this->isDistinctPersistedUser($user, $target)
            && $target->role->isStaff();
    }

    private function isDistinctPersistedUser(User $actor, User $target): bool
    {
        return $actor->exists
            && $target->exists
            && $actor->id > 0
            && $target->id > 0
            && $actor->id !== $target->id;
    }

    private function isLastActiveSuperAdmin(User $target): bool
    {
        if ($target->role !== UserRole::SuperAdmin) {
            return false;
        }

        if (! $target->exists) {
            return true;
        }

        return ! User::query()
            ->where('role', UserRole::SuperAdmin->value)
            ->whereNull('locked_at')
            ->where('id', '!=', $target->id)
            ->exists();
    }
}
