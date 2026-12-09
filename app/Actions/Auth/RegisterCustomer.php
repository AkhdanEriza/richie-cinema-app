<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\AuditCategory;
use App\Models\User;
use App\Notifications\RegistrationAttemptNotice;
use App\Support\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

final class RegisterCustomer
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function handle(array $data, Request $request): ?User
    {
        $existing = User::query()->where('email', $data['email'])->first();

        if ($existing !== null) {
            Hash::make($data['password']);
            $existing->notify(new RegistrationAttemptNotice);

            return null;
        }

        try {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
        } catch (UniqueConstraintViolationException) {
            $concurrentUser = User::query()->where('email', $data['email'])->first();

            if ($concurrentUser !== null) {
                $concurrentUser->notify(new RegistrationAttemptNotice);
            }

            return null;
        }

        $user->sendEmailVerificationNotification();

        $this->auditLogger->log(
            category: AuditCategory::Auth,
            event: 'auth.registered',
            actor: $user,
            subjectType: User::class,
            subjectId: $user->id,
            request: $request,
            metadata: [
                'email_hmac' => $this->auditLogger->emailHmac($user->email),
            ],
        );

        return $user;
    }
}
