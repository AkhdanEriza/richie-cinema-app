<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Auth\RevokeUserSessions;
use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Exceptions\AdminRuleViolation;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class LockUserAccount
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly RevokeUserSessions $revokeUserSessions,
    ) {}

    public function handle(User $actor, User $target, string $reason, Request $request): User
    {
        if ($actor->id === $target->id) {
            throw AdminRuleViolation::cannotModifyOwnAccount();
        }

        $lockedChanged = false;

        $result = DB::transaction(function () use ($actor, $target, $reason, $request, &$lockedChanged): User {
            $locked = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($locked->locked_at !== null) {
                return $locked;
            }

            if ($locked->role === UserRole::SuperAdmin) {
                $activeSuperAdminIds = User::query()
                    ->where('role', UserRole::SuperAdmin->value)
                    ->whereNull('locked_at')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->pluck('id')
                    ->all();

                if (count($activeSuperAdminIds) <= 1 && in_array($locked->id, $activeSuperAdminIds, true)) {
                    throw AdminRuleViolation::cannotLockOrDemoteLastSuperAdmin();
                }
            }

            $locked->loadMissing('cinemaStaff');
            $locked->forceFill(['locked_at' => now()])->save();
            $lockedChanged = true;

            $this->auditLogger->log(
                category: AuditCategory::Auth,
                event: 'auth.account_locked',
                actor: $actor,
                subjectType: User::class,
                subjectId: $locked->id,
                cinemaId: $locked->cinemaStaff?->cinema_id,
                request: $request,
                metadata: [
                    'target_ulid' => $locked->ulid,
                    'target_role' => $locked->role->value,
                    'reason' => $reason,
                ],
            );

            return $locked;
        });

        if ($lockedChanged) {
            $this->revokeUserSessions->handle($result);
        }

        return $result;
    }
}
