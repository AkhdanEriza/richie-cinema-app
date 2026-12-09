<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

final class EmailVerificationUrl
{
    public function hashForEmail(string $email): string
    {
        $key = config('app.key');

        return hash_hmac('sha256', Str::lower(trim($email)), is_string($key) ? $key : '');
    }

    public function generate(User $user): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            [
                'ulid' => $user->ulid,
                'hash' => $this->hashForEmail($user->getEmailForVerification()),
            ],
        );
    }

    public function matches(User $user, string $hash): bool
    {
        return hash_equals($this->hashForEmail($user->getEmailForVerification()), $hash);
    }
}
