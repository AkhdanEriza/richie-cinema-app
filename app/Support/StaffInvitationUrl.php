<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\URL;

final class StaffInvitationUrl
{
    public function generate(User $user): string
    {
        return URL::temporarySignedRoute(
            'invitations.accept.show',
            now()->addHours(24),
            ['user' => $user->ulid],
        );
    }
}
