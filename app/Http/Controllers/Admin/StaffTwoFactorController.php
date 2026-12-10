<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Auth\ResetStaffTwoFactor;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class StaffTwoFactorController extends Controller
{
    public function __invoke(
        Request $request,
        string $user,
        ResetStaffTwoFactor $resetStaffTwoFactor,
    ): RedirectResponse|JsonResponse {
        if (! Str::isUlid($user)) {
            abort(404);
        }

        $target = User::query()
            ->where('ulid', $user)
            ->whereIn('role', [
                UserRole::Validator->value,
                UserRole::CinemaAdmin->value,
                UserRole::SuperAdmin->value,
            ])
            ->firstOrFail();

        Gate::authorize('resetTwoFactor', $target);

        $actor = $request->user();
        assert($actor instanceof User);

        $resetStaffTwoFactor->handle($target, $actor, $request);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Autentikasi dua faktor staf sudah direset.',
            ]);
        }

        return back()->with('status', 'Autentikasi dua faktor staf sudah direset.');
    }
}
