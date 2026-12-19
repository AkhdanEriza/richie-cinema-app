<?php

declare(strict_types=1);

use App\Actions\Admin\CreateStaffAccount;
use App\Actions\Admin\LockUserAccount;
use App\Actions\Admin\ResendStaffInvitation;
use App\Actions\Admin\UnlockUserAccount;
use App\Actions\Admin\UpdateStaffAccount;
use App\Actions\Admin\ViewAdminCustomer;
use App\Actions\Auth\RevokeUserSessions;
use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Exceptions\AdminRuleViolation;
use App\Exceptions\StaleModelException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\CinemaStaff;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Cache::flush();
});

it('creates a staff account without password, assigns cinema, logs audits, and queues invitation', function (): void {
    Notification::fake();

    $actor = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinema = Cinema::factory()->create();

    $staff = app(CreateStaffAccount::class)->handle(
        actor: $actor,
        name: 'Raka Pratama',
        email: 'Raka.Staff@Example.com',
        role: UserRole::CinemaAdmin,
        cinema: $cinema,
        request: Request::create('/admin/staff', 'POST'),
    );

    expect($staff->email)->toBe('raka.staff@example.com')
        ->and($staff->role)->toBe(UserRole::CinemaAdmin)
        ->and($staff->password)->toBeNull()
        ->and($staff->hasUsablePassword())->toBeFalse()
        ->and($staff->email_verified_at)->toBeNull();

    $assignment = CinemaStaff::query()->where('user_id', $staff->id)->first();
    expect($assignment)->not->toBeNull()
        ->and($assignment?->cinema_id)->toBe($cinema->id);

    Notification::assertSentTo($staff, StaffInvitationNotification::class, static function (StaffInvitationNotification $notification): bool {
        return $notification instanceof ShouldQueue;
    });

    expect(AuditLog::query()->where('event', 'data.staff_created')->where('subject_id', $staff->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'auth.staff_invited')->where('subject_id', $staff->id)->exists())->toBeTrue();
})->group('T-AD-21');

it('updates staff role or cinema with audit and session revocation, while name-only edit preserves sessions', function (): void {
    $actor = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinemaA = Cinema::factory()->create(['slug' => 'cinema-a']);
    $cinemaB = Cinema::factory()->create(['slug' => 'cinema-b']);
    $target = User::factory()->cinemaAdmin($cinemaA)->withTwoFactor()->create(['name' => 'Nama Lama']);

    $request = Request::create('/admin/staff/'.$target->ulid, 'PUT');

    // Name-only change: data.staff_updated, no session invalidation
    $updated = app(UpdateStaffAccount::class)->handle(
        actor: $actor,
        target: $target,
        name: 'Nama Baru',
        role: UserRole::CinemaAdmin,
        cinema: $cinemaA,
        updatedAt: (string) $target->updated_at?->toIso8601String(),
        request: $request,
    );

    expect($updated->name)->toBe('Nama Baru')
        ->and(RevokeUserSessions::invalidatedAtMs($target->id))->toBeNull()
        ->and(AuditLog::query()->where('event', 'data.staff_updated')->where('subject_id', $target->id)->exists())->toBeTrue();

    // Role + cinema change: auth.role_changed + session revocation
    $this->travel(1)->seconds();
    app(UpdateStaffAccount::class)->handle(
        actor: $actor,
        target: $updated,
        name: 'Nama Baru',
        role: UserRole::Validator,
        cinema: $cinemaB,
        updatedAt: (string) $updated->updated_at?->toIso8601String(),
        request: $request,
    );

    $updated->refresh();
    expect($updated->role)->toBe(UserRole::Validator)
        ->and(CinemaStaff::query()->where('user_id', $target->id)->value('cinema_id'))->toBe($cinemaB->id)
        ->and(RevokeUserSessions::invalidatedAtMs($target->id))->not->toBeNull();

    $roleAudit = AuditLog::query()->where('event', 'auth.role_changed')->where('subject_id', $target->id)->first();
    expect($roleAudit)->not->toBeNull()
        ->and($roleAudit?->category)->toBe(AuditCategory::Auth);
})->group('T-AD-23');

it('rejects stale staff update with StaleModelException', function (): void {
    $actor = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinema = Cinema::factory()->create();
    $target = User::factory()->cinemaAdmin($cinema)->withTwoFactor()->create();

    expect(fn () => app(UpdateStaffAccount::class)->handle(
        actor: $actor,
        target: $target,
        name: 'Konflik',
        role: UserRole::CinemaAdmin,
        cinema: $cinema,
        updatedAt: (string) $target->updated_at?->subMinute()->toIso8601String(),
        request: Request::create('/admin/staff/'.$target->ulid, 'PUT'),
    ))->toThrow(StaleModelException::class);
})->group('T-AD-28');

it('locks and unlocks accounts with mandatory reason, audit log, and session revocation', function (): void {
    $actor = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinema = Cinema::factory()->create();
    $target = User::factory()->cinemaAdmin($cinema)->withTwoFactor()->create();

    app(LockUserAccount::class)->handle(
        actor: $actor,
        target: $target,
        reason: 'Indikasi akses mencurigakan',
        request: Request::create('/admin/staff/'.$target->ulid.'/lock', 'POST'),
    );

    $target->refresh();
    expect($target->locked_at)->not->toBeNull()
        ->and(RevokeUserSessions::invalidatedAtMs($target->id))->not->toBeNull();

    $lockAudit = AuditLog::query()->where('event', 'auth.account_locked')->where('subject_id', $target->id)->first();
    expect($lockAudit)->not->toBeNull()
        ->and($lockAudit?->metadata['reason'] ?? null)->toBe('Indikasi akses mencurigakan');

    app(UnlockUserAccount::class)->handle(
        actor: $actor,
        target: $target,
        reason: 'Sudah diverifikasi pemilik akun',
        request: Request::create('/admin/staff/'.$target->ulid.'/unlock', 'POST'),
    );

    $target->refresh();
    expect($target->locked_at)->toBeNull();

    $unlockAudit = AuditLog::query()->where('event', 'auth.account_unlocked')->where('subject_id', $target->id)->first();
    expect($unlockAudit)->not->toBeNull()
        ->and($unlockAudit?->metadata['reason'] ?? null)->toBe('Sudah diverifikasi pemilik akun');
})->group('T-AD-24');

it('prevents self-modification and locking or demoting the last active super admin', function (): void {
    $onlySuperAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $secondSuperAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinema = Cinema::factory()->create();

    // Self lock and self update rejected
    expect(fn () => app(LockUserAccount::class)->handle(
        actor: $onlySuperAdmin,
        target: $onlySuperAdmin,
        reason: 'Coba kunci diri sendiri',
        request: Request::create('/admin/staff/'.$onlySuperAdmin->ulid.'/lock', 'POST'),
    ))->toThrow(AdminRuleViolation::class);

    expect(fn () => app(UpdateStaffAccount::class)->handle(
        actor: $onlySuperAdmin,
        target: $onlySuperAdmin,
        name: 'Ubah Diri Sendiri',
        role: UserRole::CinemaAdmin,
        cinema: $cinema,
        updatedAt: (string) $onlySuperAdmin->updated_at?->toIso8601String(),
        request: Request::create('/admin/staff/'.$onlySuperAdmin->ulid, 'PUT'),
    ))->toThrow(AdminRuleViolation::class);

    // Lock second super admin so onlySuperAdmin is the sole remaining active one
    $secondSuperAdmin->forceFill(['locked_at' => now()])->save();

    $expectedMessage = (string) __('messages.admin.cannot_lock_or_demote_last_super_admin');

    expect(fn () => app(LockUserAccount::class)->handle(
        actor: $secondSuperAdmin,
        target: $onlySuperAdmin,
        reason: 'Coba kunci super admin terakhir',
        request: Request::create('/admin/staff/'.$onlySuperAdmin->ulid.'/lock', 'POST'),
    ))->toThrow(AdminRuleViolation::class, $expectedMessage);

    expect(fn () => app(UpdateStaffAccount::class)->handle(
        actor: $secondSuperAdmin,
        target: $onlySuperAdmin,
        name: $onlySuperAdmin->name,
        role: UserRole::CinemaAdmin,
        cinema: $cinema,
        updatedAt: (string) $onlySuperAdmin->updated_at?->toIso8601String(),
        request: Request::create('/admin/staff/'.$onlySuperAdmin->ulid, 'PUT'),
    ))->toThrow(AdminRuleViolation::class, $expectedMessage);
})->group('T-AD-25');

it('resends staff invitation only for unactivated unlocked staff and records audit', function (): void {
    Notification::fake();

    $actor = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinema = Cinema::factory()->create();

    $pendingStaff = User::factory()->cinemaAdmin($cinema)->create(['password' => null]);
    app(ResendStaffInvitation::class)->handle($actor, $pendingStaff, Request::create('/admin/staff/'.$pendingStaff->ulid.'/resend-invitation', 'POST'));

    Notification::assertSentToTimes($pendingStaff, StaffInvitationNotification::class, 1);
    expect(AuditLog::query()->where('event', 'data.staff_invitation_resent')->where('subject_id', $pendingStaff->id)->exists())->toBeTrue();

    $activeStaff = User::factory()->cinemaAdmin($cinema)->withTwoFactor()->create();
    expect(fn () => app(ResendStaffInvitation::class)->handle($actor, $activeStaff, Request::create('/admin/staff/'.$activeStaff->ulid.'/resend-invitation', 'POST')))
        ->toThrow(AdminRuleViolation::class);
})->group('T-AD-21');

it('records data.customer_viewed and aggregates booking summary when viewing a customer', function (): void {
    $actor = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $customer = User::factory()->create();

    Booking::factory()->for($customer)->paid()->create();
    Booking::factory()->for($customer)->pendingPayment()->create();
    Booking::factory()->for($customer)->expired()->create();

    $result = app(ViewAdminCustomer::class)->handle($actor, $customer, Request::create('/admin/customers/'.$customer->ulid, 'GET'));

    expect($result['customer']['ulid'])->toBe($customer->ulid)
        ->and($result['customer'])->not->toHaveKey('id')
        ->and($result['booking_summary'])->toBe([
            'total' => 3,
            'paid' => 1,
            'pending_payment' => 1,
            'expired' => 1,
            'cancelled' => 0,
        ]);

    $audit = AuditLog::query()->where('event', 'data.customer_viewed')->where('subject_id', $customer->id)->first();
    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Data)
        ->and($audit?->actor_user_id)->toBe($actor->id);
})->group('T-AD-20');
