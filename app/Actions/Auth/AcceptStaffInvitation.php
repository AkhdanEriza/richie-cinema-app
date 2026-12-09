<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\AuditCategory;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class AcceptStaffInvitation
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(User $user, string $password, Request $request): bool
    {
        if (! $user->role->isStaff() || $user->hasUsablePassword() || $user->locked_at !== null) {
            return false;
        }

        $updated = User::query()
            ->where('id', $user->id)
            ->whereNull('password')
            ->whereNull('locked_at')
            ->update([
                'password' => Hash::make($password),
                'email_verified_at' => now(),
                'remember_token' => Str::random(60),
                'updated_at' => now(),
            ]);

        if ($updated !== 1) {
            return false;
        }

        $user->refresh();

        $this->auditLogger->log(
            category: AuditCategory::Auth,
            event: 'auth.password_changed',
            actor: $user,
            subjectType: User::class,
            subjectId: $user->id,
            request: $request,
            metadata: [
                'via' => 'staff_invitation',
            ],
        );

        return true;
    }
}
