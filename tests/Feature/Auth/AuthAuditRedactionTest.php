<?php

declare(strict_types=1);

use App\Actions\Auth\InviteStaffUser;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\StaffInvitationUrl;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    Cache::flush();
});

test('audit logs and application logs redact passwords, reset tokens, totp secrets, codes, and recovery codes', function (): void {
    Notification::fake();

    $capturedLogs = [];
    Log::listen(function (MessageLogged $event) use (&$capturedLogs): void {
        $capturedLogs[] = $event->message.' '.json_encode($event->context);
    });

    $regPassword = 'SecretRegPassword#2026!';
    $wrongLoginPassword = 'WrongCanaryPassword#2026!';
    $updatedPassword = 'UpdatedCanaryPassword#2026!';
    $resetNewPassword = 'ResetCanaryPassword#2026!';
    $invitePassword = 'InviteCanaryPassword#2026!';

    // 1. Registration + email change attempt
    $this->post(route('register.store'), [
        'name' => 'Canary Auditor',
        'email' => 'canary-audit@example.com',
        'password' => $regPassword,
        'password_confirmation' => $regPassword,
    ])->assertRedirect(route('verification.notice'));

    $customer = User::query()->where('email', 'canary-audit@example.com')->firstOrFail();
    $customer->forceFill(['email_verified_at' => now()])->save();

    // 2. Failed login + successful login + logout
    $this->from(route('login'))
        ->post(route('login.store'), [
            'email' => $customer->email,
            'password' => $wrongLoginPassword,
        ])
        ->assertSessionHasErrors('email');

    expect(AuditLog::query()->where('event', 'auth.login_failed')->where('subject_id', $customer->id)->exists())->toBeTrue();

    $this->post(route('login.store'), [
        'email' => $customer->email,
        'password' => $regPassword,
    ])->assertRedirect(route('home', absolute: false));
    $this->assertAuthenticatedAs($customer);

    // 3. Password change
    $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->put(route('settings.password.update'), [
            'current_password' => $regPassword,
            'password' => $updatedPassword,
            'password_confirmation' => $updatedPassword,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('settings.password.edit'));

    expect(Hash::check($updatedPassword, (string) $customer->refresh()->password))->toBeTrue();

    $this->post(route('logout'))->assertRedirect(route('home'));
    $this->assertGuest();

    // 4. Password reset request & completion
    $this->post(route('password.email'), ['email' => $customer->email])
        ->assertSessionHasNoErrors();
    $resetToken = Password::broker()->createToken($customer);

    $this->post(route('password.update'), [
        'token' => $resetToken,
        'email' => $customer->email,
        'password' => $resetNewPassword,
        'password_confirmation' => $resetNewPassword,
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));

    expect(Hash::check($resetNewPassword, (string) $customer->refresh()->password))->toBeTrue();

    // 5. Admin 2FA setup, failed challenge, recovery code usage, and Super Admin reset
    $google2fa = app(Google2FA::class);
    $totpSecret = $google2fa->generateSecretKey();
    $canaryRecoveryCode = 'CANARY-RECOV-1234';

    $admin = User::factory()->withRole(UserRole::CinemaAdmin)->create([
        'email' => 'canary-admin@example.com',
    ]);

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('two-factor.enable'))
        ->assertRedirect();

    $admin->forceFill([
        'two_factor_secret' => Crypt::encrypt($totpSecret),
        'two_factor_recovery_codes' => Crypt::encrypt(json_encode([$canaryRecoveryCode, 'BACKUP-CODE-2222'])),
        'two_factor_confirmed_at' => null,
    ])->save();

    $ts = $google2fa->getTimestamp();
    $validTotp = $google2fa->oathTotp($totpSecret, $ts);
    $windowCodes = [
        $google2fa->oathTotp($totpSecret, $ts - 1),
        $validTotp,
        $google2fa->oathTotp($totpSecret, $ts + 1),
    ];
    $bogusTotp = collect(['748291', '748292', '748293', '748294'])
        ->first(static fn (string $candidate): bool => ! in_array($candidate, $windowCodes, true)) ?? '639184';

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('two-factor.confirm'), ['code' => $validTotp])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($admin->refresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();

    Auth::guard('web')->logout();
    session()->invalidate();
    Auth::forgetGuards();

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->post(route('two-factor.login.store'), ['code' => $bogusTotp])
        ->assertSessionHasErrors('code');
    expect(AuditLog::query()->where('event', 'auth.two_factor_challenge_failed')->where('subject_id', $admin->id)->exists())->toBeTrue();

    $this->post(route('two-factor.login.store'), ['recovery_code' => $canaryRecoveryCode])
        ->assertRedirect();
    $this->assertAuthenticatedAs($admin);
    expect(AuditLog::query()->where('event', 'auth.two_factor_recovery_used')->where('actor_user_id', $admin->id)->exists())->toBeTrue();

    $this->post(route('logout'))->assertRedirect(route('home'));

    // 6. Staff invitation + acceptance + Super Admin reset
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $invited = app(InviteStaffUser::class)->handle('Canary Staff', 'canary-staff@example.com', UserRole::Validator, $superAdmin);
    $inviteUrl = app(StaffInvitationUrl::class)->generate($invited);

    $this->post($inviteUrl, [
        'password' => $invitePassword,
        'password_confirmation' => $invitePassword,
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));

    expect(Hash::check($invitePassword, (string) $invited->refresh()->password))->toBeTrue();

    $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.staff.reset-2fa', ['user' => $admin->ulid]))
        ->assertRedirect();

    expect(AuditLog::query()->where('event', 'auth.two_factor_reset_by_admin')->where('subject_id', $admin->id)->exists())->toBeTrue();

    $serializedAudits = AuditLog::query()
        ->get()
        ->map(static fn (AuditLog $log): string => json_encode($log->toArray(), JSON_THROW_ON_ERROR))
        ->implode("\n");

    $serializedLogs = implode("\n", $capturedLogs);

    $canarySecrets = [
        $regPassword,
        $wrongLoginPassword,
        $updatedPassword,
        $resetNewPassword,
        $invitePassword,
        $resetToken,
        $totpSecret,
        $validTotp,
        $bogusTotp,
        $canaryRecoveryCode,
    ];

    foreach ($canarySecrets as $secret) {
        expect($serializedAudits)->not->toContain($secret);
        expect($serializedLogs)->not->toContain($secret);
    }

    expect(AuditLog::query()->count())->toBeGreaterThanOrEqual(8);
})->group('T-AU-39');
