<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Auth\RevokeUserSessions;
use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Exceptions\AdminRuleViolation;
use App\Models\Cinema;
use App\Models\CinemaStaff;
use App\Models\User;
use App\Support\AuditDiff;
use App\Support\AuditLogger;
use App\Support\OptimisticLock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class UpdateStaffAccount
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly RevokeUserSessions $revokeUserSessions,
    ) {}

    public function handle(
        User $actor,
        User $target,
        string $name,
        UserRole $role,
        ?Cinema $cinema,
        string $updatedAt,
        Request $request,
    ): User {
        if ($actor->id === $target->id) {
            throw AdminRuleViolation::cannotModifyOwnAccount();
        }

        if (! $role->isStaff()) {
            throw new InvalidArgumentException('Peran akun staf tidak valid.');
        }

        if ($role !== UserRole::SuperAdmin && ! $cinema instanceof Cinema) {
            throw new InvalidArgumentException('Bioskop wajib dipilih untuk Admin Bioskop dan Petugas Validasi.');
        }

        $updated = DB::transaction(function () use ($actor, $target, $name, $role, $cinema, $updatedAt, $request): User {
            $locked = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            OptimisticLock::assertFresh($locked, $updatedAt);

            $locked->load('cinemaStaff.cinema:id,slug');

            $oldRole = $locked->role;
            $oldCinemaId = $locked->cinemaStaff?->cinema_id;
            $before = [
                'name' => $locked->name,
                'role' => $oldRole->value,
                'cinema_slug' => $locked->cinemaStaff?->cinema?->slug,
            ];

            if ($oldRole === UserRole::SuperAdmin && $role !== UserRole::SuperAdmin) {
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

            $locked->name = $name;
            $locked->role = $role;
            $locked->updated_at = now();
            $locked->save();

            $newCinemaId = null;
            $newCinemaSlug = null;

            if ($role === UserRole::SuperAdmin) {
                CinemaStaff::query()->where('user_id', $locked->id)->delete();
            } else {
                CinemaStaff::query()->updateOrCreate(
                    ['user_id' => $locked->id],
                    ['cinema_id' => $cinema->id],
                );
                $newCinemaId = $cinema->id;
                $newCinemaSlug = $cinema->slug;
            }

            $after = [
                'name' => $locked->name,
                'role' => $locked->role->value,
                'cinema_slug' => $newCinemaSlug,
            ];

            $privilegeChanged = ($oldRole !== $role) || ($oldCinemaId !== $newCinemaId);

            $this->auditLogger->log(
                category: $privilegeChanged ? AuditCategory::Auth : AuditCategory::Data,
                event: $privilegeChanged ? 'auth.role_changed' : 'data.staff_updated',
                actor: $actor,
                subjectType: User::class,
                subjectId: $locked->id,
                cinemaId: $newCinemaId ?? $oldCinemaId,
                request: $request,
                metadata: [
                    'target_ulid' => $locked->ulid,
                    ...AuditDiff::between($before, $after),
                ],
            );

            // Revoke before commit so a revocation failure rolls back the DB change and allows clean retry.
            if ($privilegeChanged) {
                $this->revokeUserSessions->handle($locked);
            }

            return $locked;
        }, 3);

        return $updated;
    }
}
