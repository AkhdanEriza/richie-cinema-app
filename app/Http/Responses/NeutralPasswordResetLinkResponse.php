<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Enums\AuditCategory;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

final class NeutralPasswordResetLinkResponse implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function toResponse($request): Response
    {
        $rawEmail = $request->input(Fortify::email());
        $normalizedEmail = is_string($rawEmail) ? Str::lower(trim($rawEmail)) : '';

        $this->auditLogger->log(
            category: AuditCategory::Auth,
            event: 'auth.password_reset_requested',
            request: $request,
            metadata: [
                'email_hmac' => $this->auditLogger->emailHmac($normalizedEmail),
            ],
        );

        $message = (string) __('passwords.sent');

        if ($request->wantsJson()) {
            return new JsonResponse(['message' => $message], 200);
        }

        return back()->with('status', $message);
    }
}
