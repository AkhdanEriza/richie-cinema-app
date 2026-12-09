<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Models\User;
use App\Support\SafeRedirect;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

final class LoginResponse implements LoginResponseContract
{
    public function __construct(
        private readonly SafeRedirect $safeRedirect,
    ) {}

    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        $user = $request->user();
        $target = $user instanceof User
            ? $this->safeRedirect->intended($request, $user)
            : route('home', absolute: false);

        return redirect()->to($target);
    }
}
