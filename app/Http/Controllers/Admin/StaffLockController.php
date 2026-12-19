<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\LockUserAccount;
use App\Actions\Admin\UnlockUserAccount;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AccountLockRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class StaffLockController extends Controller
{
    public function lock(
        AccountLockRequest $request,
        string $user,
        LockUserAccount $lockUserAccount,
    ): RedirectResponse {
        $target = $this->findStaffOrFail($user);
        Gate::authorize('lock', $target);

        $actor = $request->user();
        assert($actor instanceof User);

        /** @var array{reason: string} $validated */
        $validated = $request->validated();

        $lockUserAccount->handle($actor, $target, $validated['reason'], $request);

        return to_route('admin.staff.show', ['user' => $target->ulid])
            ->with('flash.success', __('messages.admin.staff_locked'));
    }

    public function unlock(
        AccountLockRequest $request,
        string $user,
        UnlockUserAccount $unlockUserAccount,
    ): RedirectResponse {
        $target = $this->findStaffOrFail($user);
        Gate::authorize('lock', $target);

        $actor = $request->user();
        assert($actor instanceof User);

        /** @var array{reason: string} $validated */
        $validated = $request->validated();

        $unlockUserAccount->handle($actor, $target, $validated['reason'], $request);

        return to_route('admin.staff.show', ['user' => $target->ulid])
            ->with('flash.success', __('messages.admin.staff_unlocked'));
    }

    private function findStaffOrFail(string $ulid): User
    {
        if (! Str::isUlid($ulid)) {
            abort(404);
        }

        return User::query()
            ->where('ulid', $ulid)
            ->whereIn('role', [
                UserRole::SuperAdmin->value,
                UserRole::CinemaAdmin->value,
                UserRole::Validator->value,
            ])
            ->firstOrFail();
    }
}
