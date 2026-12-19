<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ResendStaffInvitation;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class StaffInvitationController extends Controller
{
    public function __invoke(
        Request $request,
        string $user,
        ResendStaffInvitation $resendInvitation,
    ): RedirectResponse {
        if (! Str::isUlid($user)) {
            abort(404);
        }

        $target = User::query()
            ->where('ulid', $user)
            ->whereIn('role', [
                UserRole::SuperAdmin->value,
                UserRole::CinemaAdmin->value,
                UserRole::Validator->value,
            ])
            ->firstOrFail();

        Gate::authorize('update', $target);

        $actor = $request->user();
        assert($actor instanceof User);

        $resendInvitation->handle($actor, $target, $request);

        return back()->with('flash.success', __('messages.admin.staff_invitation_resent'));
    }
}
