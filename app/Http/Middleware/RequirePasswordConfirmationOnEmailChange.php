<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class RequirePasswordConfirmationOnEmailChange
{
    public function __construct(
        private readonly RequirePassword $requirePassword,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $rawEmail = $request->input('email');

        if ($user instanceof User && is_string($rawEmail)) {
            $cleanedEmail = preg_replace('/\p{Cc}+/u', '', $rawEmail);
            $normalizedEmail = Str::lower(trim(is_string($cleanedEmail) ? $cleanedEmail : $rawEmail));

            if ($normalizedEmail !== '' && $normalizedEmail !== $user->email) {
                /** @var Response $response */
                $response = $this->requirePassword->handle($request, $next);

                return $response;
            }
        }

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
