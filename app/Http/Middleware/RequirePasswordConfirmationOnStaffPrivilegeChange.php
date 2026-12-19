<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\User;
use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class RequirePasswordConfirmationOnStaffPrivilegeChange
{
    public function __construct(
        private readonly RequirePassword $requirePassword,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $rawUser = $request->route('user');

        if (is_string($rawUser) && Str::isUlid($rawUser)) {
            $target = User::query()
                ->with('cinemaStaff.cinema:id,slug')
                ->where('ulid', $rawUser)
                ->whereIn('role', [
                    UserRole::SuperAdmin->value,
                    UserRole::CinemaAdmin->value,
                    UserRole::Validator->value,
                ])
                ->first();

            if ($target instanceof User) {
                $rawRole = $request->input('role');
                $inputRole = is_string($rawRole) ? strtolower(trim($rawRole)) : $target->role->value;

                $rawCinema = $request->input('cinema');
                $inputCinema = is_string($rawCinema) && trim($rawCinema) !== ''
                    ? strtolower(trim($rawCinema))
                    : null;

                $currentCinema = $target->cinemaStaff?->cinema?->slug;

                if ($inputRole !== $target->role->value || ($inputRole !== UserRole::SuperAdmin->value && $inputCinema !== $currentCinema)) {
                    /** @var Response $response */
                    $response = $this->requirePassword->handle($request, $next);

                    return $response;
                }
            }
        }

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
