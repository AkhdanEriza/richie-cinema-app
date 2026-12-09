<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

final class ResetStaffTwoFactor
{
    public function __construct(
        private readonly RevokeUserSessions $revokeUserSessions,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(User $target, ?User $actor = null, ?Request $request = null): void
    {
        if ($actor !== null) {
            if ($actor->role !== UserRole::SuperAdmin || $actor->id === $target->id) {
                throw new AuthorizationException('Kamu tidak berhak mereset 2FA akun ini.');
            }
        }

        $target->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->revokeUserSessions->handle($target);

        $this->auditLogger->log(
            category: AuditCategory::Auth,
            event: 'auth.two_factor_reset_by_admin',
            actor: $actor,
            subjectType: User::class,
            subjectId: $target->id,
            request: $request,
            metadata: [
                'via' => $actor !== null ? 'admin_panel' : 'artisan_cli',
                'target_ulid' => $target->ulid,
            ],
        );
    }
}
