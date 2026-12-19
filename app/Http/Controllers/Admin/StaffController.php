<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateStaffAccount;
use App\Actions\Admin\ListAdminStaff;
use App\Actions\Admin\UpdateStaffAccount;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StaffIndexRequest;
use App\Http\Requests\Admin\StaffStoreRequest;
use App\Http\Requests\Admin\StaffUpdateRequest;
use App\Http\Resources\Admin\AdminStaffResource;
use App\Models\Cinema;
use App\Models\User;
use App\Support\AdminPageContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class StaffController extends Controller
{
    public function index(
        StaffIndexRequest $request,
        ListAdminStaff $listStaff,
        AdminPageContext $context,
    ): Response {
        Gate::authorize('viewAny', User::class);

        $actor = $request->user();
        assert($actor instanceof User);

        /** @var array{q: string|null, role: string|null, cinema: string|null, status: string, page: int, per_page: int, sort: string, direction: string} $validated */
        $validated = $request->validated();

        return Inertia::render('admin/staff/index', [
            ...$listStaff->handle($validated),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function create(Request $request, AdminPageContext $context): Response
    {
        Gate::authorize('create', User::class);

        $actor = $request->user();
        assert($actor instanceof User);

        return Inertia::render('admin/staff/form', [
            'staff' => null,
            'cinemas' => $this->cinemaOptions(),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function store(
        StaffStoreRequest $request,
        CreateStaffAccount $createStaff,
    ): RedirectResponse {
        Gate::authorize('create', User::class);

        $actor = $request->user();
        assert($actor instanceof User);

        /** @var array{name: string, email: string, role: string, cinema: string} $validated */
        $validated = $request->validated();

        $role = UserRole::from($validated['role']);
        $cinema = Cinema::query()->where('slug', $validated['cinema'])->firstOrFail();

        $staff = $createStaff->handle($actor, $validated['name'], $validated['email'], $role, $cinema, $request);

        return to_route('admin.staff.show', ['user' => $staff->ulid])
            ->with('flash.success', __('messages.admin.staff_created'));
    }

    public function show(
        Request $request,
        string $user,
        AdminPageContext $context,
    ): Response {
        $target = $this->findStaffOrFail($user);
        Gate::authorize('view', $target);

        $actor = $request->user();
        assert($actor instanceof User);

        $target->load('cinemaStaff.cinema:id,slug,name');

        return Inertia::render('admin/staff/show', [
            'staff' => (new AdminStaffResource($target))->resolve(),
            'permissions' => [
                'can_edit' => Gate::allows('update', $target),
                'can_lock' => $target->locked_at === null && Gate::allows('lock', $target),
                'can_unlock' => $target->locked_at !== null && Gate::allows('lock', $target),
                'can_resend_invitation' => ! $target->hasUsablePassword() && $target->locked_at === null && Gate::allows('update', $target),
                'can_reset_two_factor' => $target->hasEnabledTwoFactorAuthentication() && Gate::allows('resetTwoFactor', $target),
            ],
            'admin' => $context->forUser($actor),
        ]);
    }

    public function edit(
        Request $request,
        string $user,
        AdminPageContext $context,
    ): Response {
        $target = $this->findStaffOrFail($user);
        Gate::authorize('update', $target);

        $actor = $request->user();
        assert($actor instanceof User);

        $target->load('cinemaStaff.cinema:id,slug,name');

        return Inertia::render('admin/staff/form', [
            'staff' => (new AdminStaffResource($target))->resolve(),
            'cinemas' => $this->cinemaOptions(),
            'can_change_role' => Gate::allows('changeRole', $target),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function update(
        StaffUpdateRequest $request,
        string $user,
        UpdateStaffAccount $updateStaff,
    ): RedirectResponse {
        $target = $this->findStaffOrFail($user);
        Gate::authorize('update', $target);

        $actor = $request->user();
        assert($actor instanceof User);

        /** @var array{name: string, role: string, cinema?: string|null, updated_at: string} $validated */
        $validated = $request->validated();

        $role = UserRole::from($validated['role']);
        $target->loadMissing('cinemaStaff.cinema:id,slug');
        $currentCinemaSlug = $target->cinemaStaff?->cinema?->slug;
        $requestedCinemaSlug = $role === UserRole::SuperAdmin ? null : ($validated['cinema'] ?? null);

        if ($role !== $target->role || $requestedCinemaSlug !== $currentCinemaSlug) {
            Gate::authorize('changeRole', $target);
        }

        $cinema = $role !== UserRole::SuperAdmin && is_string($requestedCinemaSlug)
            ? Cinema::query()->where('slug', $requestedCinemaSlug)->firstOrFail()
            : null;

        $updated = $updateStaff->handle(
            $actor,
            $target,
            $validated['name'],
            $role,
            $cinema,
            $validated['updated_at'],
            $request,
        );

        return to_route('admin.staff.show', ['user' => $updated->ulid])
            ->with('flash.success', __('messages.admin.staff_updated'));
    }

    private function findStaffOrFail(string $ulid): User
    {
        if (! Str::isUlid($ulid)) {
            abort(404);
        }

        return User::query()
            ->where('ulid', $ulid)
            ->whereIn('role', [
                UserRole::SuperAdmin->value,
                UserRole::CinemaAdmin->value,
                UserRole::Validator->value,
            ])
            ->firstOrFail();
    }

    /**
     * @return list<array{slug: string, name: string}>
     */
    private function cinemaOptions(): array
    {
        return array_values(
            Cinema::query()
                ->orderBy('name')
                ->get(['slug', 'name'])
                ->map(static fn (Cinema $cinema): array => [
                    'slug' => $cinema->slug,
                    'name' => $cinema->name,
                ])
                ->all(),
        );
    }
}
