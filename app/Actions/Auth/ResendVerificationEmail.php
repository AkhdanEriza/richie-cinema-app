<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;

final class ResendVerificationEmail
{
    public function handle(?User $authenticatedUser, ?string $email): bool
    {
        if ($authenticatedUser !== null) {
            if ($authenticatedUser->hasVerifiedEmail()) {
                return false;
            }

            $authenticatedUser->sendEmailVerificationNotification();

            return true;
        }

        if ($email !== null) {
            $user = User::query()->where('email', $email)->first();

            if ($user !== null && ! $user->hasVerifiedEmail()) {
                $user->sendEmailVerificationNotification();
            }
        }

        return true;
    }
}
