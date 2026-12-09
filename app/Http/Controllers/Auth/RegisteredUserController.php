<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\RegisterCustomer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\RegisterViewResponse;

final class RegisteredUserController extends Controller
{
    public const NEUTRAL_STATUS = 'Jika alamat bisa didaftarkan, kami sudah mengirim email verifikasi. Cek kotak masuk kamu.';

    public function create(): RegisterViewResponse
    {
        return app(RegisterViewResponse::class);
    }

    public function store(RegisterRequest $request, RegisterCustomer $registerCustomer): RedirectResponse
    {
        /** @var array{name: string, email: string, password: string} $validated */
        $validated = $request->validated();

        $registerCustomer->handle($validated, $request);

        return redirect()
            ->route('verification.notice')
            ->with('status', self::NEUTRAL_STATUS);
    }
}
