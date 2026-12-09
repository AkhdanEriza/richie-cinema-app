<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AcceptStaffInvitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptStaffInvitationRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class StaffInvitationController extends Controller
{
    public function show(Request $request, User $user): Response|RedirectResponse
    {
        if (! $user->role->isStaff()) {
            abort(404);
        }

        if ($user->hasUsablePassword() || $user->locked_at !== null) {
            return redirect()
                ->route('login')
                ->with('status', 'Undangan ini sudah tidak berlaku. Silakan masuk dengan akun kamu.');
        }

        return Inertia::render('auth/AcceptInvitation', [
            'name' => $user->name,
            'submitUrl' => $request->fullUrl(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(
        AcceptStaffInvitationRequest $request,
        User $user,
        AcceptStaffInvitation $acceptStaffInvitation,
    ): RedirectResponse {
        if (! $user->role->isStaff()) {
            abort(404);
        }

        /** @var array{password: string} $validated */
        $validated = $request->validated();

        if (! $acceptStaffInvitation->handle($user, $validated['password'], $request)) {
            return redirect()
                ->route('login')
                ->with('status', 'Undangan ini sudah tidak berlaku. Silakan masuk dengan akun kamu.');
        }

        return redirect()
            ->route('login')
            ->with('status', 'Password akun staf kamu sudah diatur. Silakan masuk untuk melanjutkan.');
    }
}
