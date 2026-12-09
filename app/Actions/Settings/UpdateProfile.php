<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Enums\AuditCategory;
use App\Models\User;
use App\Notifications\EmailChangedNoticeNotification;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

final class UpdateProfile
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{name: string, email: string}  $validated
     */
    public function handle(User $user, array $validated, Request $request): void
    {
        $oldEmail = $user->email;
        $emailChanged = $validated['email'] !== $oldEmail;

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ]);

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        if (! $emailChanged) {
            return;
        }

        $user->sendEmailVerificationNotification();

        Notification::route('mail', $oldEmail)
            ->notify(new EmailChangedNoticeNotification($user->name));

        $this->auditLogger->log(
            category: AuditCategory::Auth,
            event: 'auth.email_changed',
            actor: $user,
            subjectType: User::class,
            subjectId: $user->id,
            request: $request,
            metadata: [
                'old_email_hmac' => $this->auditLogger->emailHmac($oldEmail),
                'new_email_hmac' => $this->auditLogger->emailHmac($user->email),
            ],
        );
    }
}
