<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Enums\AuditCategory;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\SafeRedirect;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

final class TwoFactorLoginResponse implements TwoFactorLoginResponseContract
{
    public function __construct(
        private readonly SafeRedirect $safeRedirect,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function toResponse($request): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            $remember = (bool) $request->session()->pull('auth.pending_remember', false)
                && $user->role->allowsRememberMe();

            $now = now();
            $request->session()->put([
                'auth.logged_in_at' => $now->timestamp,
                'auth.last_activity_at' => $now->timestamp,
                'auth.session_issued_at_ms' => $now->getTimestampMs(),
                'auth.remembered' => $remember,
            ]);

            $this->auditLogger->log(
                category: AuditCategory::Auth,
                event: 'auth.login_succeeded',
                actor: $user,
                subjectType: User::class,
                subjectId: $user->id,
                request: $request,
                metadata: [
                    'method' => 'two_factor',
                ],
            );
        }

        if ($request->wantsJson()) {
            return new JsonResponse('', 204);
        }

        $target = $user instanceof User
            ? $this->safeRedirect->intended($request, $user)
            : route('home', absolute: false);

        return redirect()->to($target);
    }
}
