<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class InviteStaffUser
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(
        string $name,
        string $email,
        UserRole $role,
        ?User $actor = null,
        ?Request $request = null,
    ): User {
        if (! $role->isStaff()) {
            throw new InvalidArgumentException('Peran undangan harus berupa peran staf.');
        }

        $user = DB::transaction(function () use ($name, $email, $role, $actor, $request): User {
            $user = new User;
            $user->fill([
                'name' => $name,
                'email' => Str::lower(trim($email)),
            ]);
            $user->role = $role;
            $user->password = null;
            $user->email_verified_at = null;
            $user->save();

            $this->auditLogger->log(
                category: AuditCategory::Auth,
                event: 'auth.staff_invited',
                actor: $actor,
                subjectType: User::class,
                subjectId: $user->id,
                request: $request,
                metadata: [
                    'role' => $role->value,
                    'target_ulid' => $user->ulid,
                ],
            );

            return $user;
        });

        $user->notify(new StaffInvitationNotification);

        return $user;
    }

    public function resend(User $user, ?User $actor = null, ?Request $request = null): void
    {
        if (! $user->role->isStaff() || $user->hasUsablePassword() || $user->locked_at !== null) {
            return;
        }

        $user->notify(new StaffInvitationNotification);

        $this->auditLogger->log(
            category: AuditCategory::Auth,
            event: 'auth.staff_invited',
            actor: $actor,
            subjectType: User::class,
            subjectId: $user->id,
            request: $request,
            metadata: [
                'resent' => true,
                'role' => $user->role->value,
                'target_ulid' => $user->ulid,
            ],
        );
    }
}
