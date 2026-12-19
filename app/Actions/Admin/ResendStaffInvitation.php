<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Exceptions\AdminRuleViolation;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use App\Support\AuditLogger;
use Illuminate\Http\Request;

final class ResendStaffInvitation
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(User $actor, User $target, Request $request): void
    {
        if (! $target->role->isStaff() || $target->hasUsablePassword() || $target->locked_at !== null) {
            throw AdminRuleViolation::staffInvitationNotResendable();
        }

        $target->loadMissing('cinemaStaff');
        $target->notify(new StaffInvitationNotification);

        $this->auditLogger->log(
            category: AuditCategory::Data,
            event: 'data.staff_invitation_resent',
            actor: $actor,
            subjectType: User::class,
            subjectId: $target->id,
            cinemaId: $target->cinemaStaff?->cinema_id,
            request: $request,
            metadata: [
                'target_ulid' => $target->ulid,
                'role' => $target->role->value,
            ],
        );
    }
}
