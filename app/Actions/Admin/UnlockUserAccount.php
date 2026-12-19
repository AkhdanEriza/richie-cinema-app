<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class UnlockUserAccount
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(User $actor, User $target, string $reason, Request $request): User
    {
        return DB::transaction(function () use ($actor, $target, $reason, $request): User {
            $locked = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($locked->locked_at === null) {
                return $locked;
            }

            $locked->loadMissing('cinemaStaff');
            $locked->forceFill(['locked_at' => null])->save();

            $this->auditLogger->log(
                category: AuditCategory::Auth,
                event: 'auth.account_unlocked',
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
    }
}
