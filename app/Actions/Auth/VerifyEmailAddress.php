<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\AuditCategory;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\EmailVerificationUrl;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class VerifyEmailAddress
{
    public function __construct(
        private readonly EmailVerificationUrl $verificationUrl,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(string $ulid, string $hash, Request $request): User
    {
        if (! Str::isUlid($ulid)) {
            abort(403);
        }

        $user = User::query()->where('ulid', $ulid)->first();

        if ($user === null || ! $this->verificationUrl->matches($user, $hash)) {
            abort(403);
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));

            $this->auditLogger->log(
                category: AuditCategory::Auth,
                event: 'auth.email_verified',
                actor: $user,
                subjectType: User::class,
                subjectId: $user->id,
                request: $request,
            );
        }

        return $user;
    }
}
