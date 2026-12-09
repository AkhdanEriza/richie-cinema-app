<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\UpdatePassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/Password', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function update(PasswordUpdateRequest $request, UpdatePassword $updatePassword): RedirectResponse
    {
        $user = $request->user();
        assert($user instanceof User);

        /** @var array{password: string} $validated */
        $validated = $request->validated();

        $updatePassword->handle($user, $validated['password'], $request);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Password kamu sudah diperbarui.']);

        return to_route('settings.password.edit');
    }
}
