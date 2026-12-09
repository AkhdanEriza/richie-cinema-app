<?php

declare(strict_types=1);

use App\Actions\Auth\InviteStaffUser;
use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use App\Support\StaffInvitationUrl;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Cache::flush();
});

test('invited staff has no default password, activates via 24h signed link, and admin is forced into 2fa setup', function (): void {
    Notification::fake();

    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();

    $invited = app(InviteStaffUser::class)->handle(
        name: 'Sari Wulandari',
        email: 'Sari.Admin@Example.com',
        role: UserRole::CinemaAdmin,
        actor: $superAdmin,
    );

    expect($invited->email)->toBe('sari.admin@example.com')
        ->and($invited->role)->toBe(UserRole::CinemaAdmin)
        ->and($invited->password)->toBeNull()
        ->and($invited->hasUsablePassword())->toBeFalse()
        ->and($invited->email_verified_at)->toBeNull();

    Notification::assertSentTo($invited, StaffInvitationNotification::class, function (StaffInvitationNotification $notification): bool {
        return $notification instanceof ShouldQueue;
    });

    $inviteAudit = AuditLog::query()
        ->where('event', 'auth.staff_invited')
        ->where('subject_id', $invited->id)
        ->first();

    expect($inviteAudit)->not->toBeNull()
        ->and($inviteAudit?->category)->toBe(AuditCategory::Auth);

    app(InviteStaffUser::class)->resend($invited, $superAdmin);
    Notification::assertSentToTimes($invited, StaffInvitationNotification::class, 2);

    $resentAudit = AuditLog::query()
        ->where('event', 'auth.staff_invited')
        ->where('subject_id', $invited->id)
        ->orderByDesc('id')
        ->first();
    expect($resentAudit?->metadata['resent'] ?? null)->toBeTrue();

    // Unactivated account cannot log in with common defaults
    $this->post(route('login.store'), [
        'email' => $invited->email,
        'password' => 'password',
    ])->assertSessionHasErrors('email');
    $this->assertGuest();

    $signedUrl = app(StaffInvitationUrl::class)->generate($invited);

    // Tampered link rejected
    $this->get($signedUrl.'tamper')->assertForbidden();

    // Signed URL renders invitation form with no-store header
    $showResponse = $this->get($signedUrl);
    $showResponse->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/AcceptInvitation')
            ->where('name', 'Sari Wulandari')
            ->has('passwordRules'),
        );
    expect($showResponse->headers->get('Cache-Control'))->toContain('no-store');

    // Weak or identity password rejected
    $this->post($signedUrl, [
        'password' => 'pendek123',
        'password_confirmation' => 'pendek123',
    ])->assertSessionHasErrors('password');

    $this->post($signedUrl, [
        'password' => 'sari.admin rahasia banget',
        'password_confirmation' => 'sari.admin rahasia banget',
    ])->assertSessionHasErrors('password');

    // Valid strong password activates staff account
    $this->post($signedUrl, [
        'password' => 'cahaya senja di cikarang',
        'password_confirmation' => 'cahaya senja di cikarang',
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));

    $invited->refresh();
    expect($invited->hasUsablePassword())->toBeTrue()
        ->and(Hash::check('cahaya senja di cikarang', (string) $invited->password))->toBeTrue()
        ->and($invited->email_verified_at)->not->toBeNull();

    // Resend after activation is a no-op
    app(InviteStaffUser::class)->resend($invited, $superAdmin);
    Notification::assertSentToTimes($invited, StaffInvitationNotification::class, 2);

    // Reusing the same signed URL afterward redirects without changing password
    $this->get($signedUrl)->assertRedirect(route('login'));
    $this->post($signedUrl, [
        'password' => 'password pengganti jahat',
        'password_confirmation' => 'password pengganti jahat',
    ])->assertRedirect(route('login'));
    expect(Hash::check('cahaya senja di cikarang', (string) $invited->refresh()->password))->toBeTrue();

    // First login forces CinemaAdmin to set up 2FA
    $this->post(route('login.store'), [
        'email' => $invited->email,
        'password' => 'cahaya senja di cikarang',
    ])->assertRedirect(route('settings.two-factor.show', absolute: false));

    // Expired invitation link (> 24 hours) rejected
    $secondStaff = app(InviteStaffUser::class)->handle(
        name: 'Andi Petugas',
        email: 'andi.validator@example.com',
        role: UserRole::Validator,
        actor: $superAdmin,
    );
    $expiredUrl = app(StaffInvitationUrl::class)->generate($secondStaff);

    $this->travel(25)->hours();

    $this->get($expiredUrl)->assertForbidden();
    $this->post($expiredUrl, [
        'password' => 'langit malam di cikarang',
        'password_confirmation' => 'langit malam di cikarang',
    ])->assertForbidden();
})->group('T-AU-38');
