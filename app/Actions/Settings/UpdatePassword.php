<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Actions\Auth\RevokeUserSessions;
use App\Enums\AuditCategory;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

final class UpdatePassword
{
    public function __construct(
        private readonly RevokeUserSessions $revokeUserSessions,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(User $user, string $newPassword, Request $request): void
    {
        $user->forceFill([
            'password' => $newPassword,
            'remember_token' => Str::random(60),
        ])->save();

        Auth::guard('web')->setUser($user);

        $this->revokeUserSessions->handle($user, $request);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $this->auditLogger->log(
            category: AuditCategory::Auth,
            event: 'auth.password_changed',
            actor: $user,
            subjectType: User::class,
            subjectId: $user->id,
            request: $request,
        );

        $user->notify(new PasswordChangedNotification('changed'));
    }
}
