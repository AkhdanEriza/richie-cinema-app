<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\TwoFactorAuthenticationProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider as TwoFactorAuthenticationProviderContract;
use Laravel\Fortify\Features;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
    Cache::flush();
});

test('admins without confirmed 2fa are forced to setup page while validators and customers are exempt', function (): void {
    $cinemaAdmin = User::factory()->withRole(UserRole::CinemaAdmin)->create();
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->create();
    $validator = User::factory()->withRole(UserRole::Validator)->create();
    $customer = User::factory()->create();

    $this->actingAs($cinemaAdmin)
        ->get(route('dashboard'))
        ->assertRedirect(route('settings.two-factor.show'));

    $this->actingAs($cinemaAdmin)
        ->getJson(route('dashboard'))
        ->assertForbidden();

    $this->actingAs($superAdmin)
        ->get(route('dashboard'))
        ->assertRedirect(route('settings.two-factor.show'));

    $this->actingAs($validator)
        ->get(route('dashboard'))
        ->assertOk();

    $this->actingAs($customer)
        ->get(route('dashboard'))
        ->assertOk();

    $confirmedAdmin = User::factory()->withRole(UserRole::CinemaAdmin)->withTwoFactor()->create();

    $this->actingAs($confirmedAdmin)
        ->get(route('dashboard'))
        ->assertOk();
})->group('T-AU-31');

test('enabling 2fa without confirming code does not satisfy enforcement and confirmation revokes other sessions', function (): void {
    $admin = User::factory()->withRole(UserRole::CinemaAdmin)->create();

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ]);

    $otherDeviceIssuedAtMs = session()->get('auth.session_issued_at_ms');
    $otherDevicePasswordHash = session()->get('password_hash_web');

    $this->travel(50)->milliseconds();

    $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('two-factor.enable'))
        ->assertRedirect();

    $admin->refresh();

    expect($admin->two_factor_secret)->not->toBeNull()
        ->and($admin->two_factor_confirmed_at)->toBeNull()
        ->and($admin->hasEnabledTwoFactorAuthentication())->toBeFalse();

    // Admin is still blocked until TOTP code confirmation completes
    $this->get(route('dashboard'))
        ->assertRedirect(route('settings.two-factor.show'));

    $secret = Crypt::decrypt((string) $admin->two_factor_secret);
    $code = app(Google2FA::class)->getCurrentOtp($secret);

    $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('two-factor.confirm'), [
            'code' => $code,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($admin->refresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    $this->get(route('dashboard'))->assertOk();

    $audit = AuditLog::query()
        ->where('event', 'auth.two_factor_enabled')
        ->where('actor_user_id', $admin->id)
        ->first();
    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Auth);

    // Pre-confirmation session on another device is invalidated immediately
    Auth::forgetGuards();
    $this->actingAs($admin)
        ->withSession([
            'auth.logged_in_at' => now()->subMinutes(5)->getTimestamp(),
            'auth.last_activity_at' => now()->getTimestamp(),
            'auth.session_issued_at_ms' => is_int($otherDeviceIssuedAtMs) ? $otherDeviceIssuedAtMs : now()->subSeconds(5)->getTimestampMs(),
            'password_hash_web' => $otherDevicePasswordHash,
        ])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));
})->group('T-AU-32');

test('totp codes are verified once, invalid attempts are audited, and replaying the same code is rejected', function (): void {
    $provider = app(TwoFactorAuthenticationProviderContract::class);
    expect($provider)->toBeInstanceOf(TwoFactorAuthenticationProvider::class);

    $google2fa = app(Google2FA::class);
    $secret = $google2fa->generateSecretKey();
    $currentTimestamp = $google2fa->getTimestamp();
    $currentCode = $google2fa->oathTotp($secret, $currentTimestamp);
    $nextCode = $google2fa->oathTotp($secret, $currentTimestamp + 1);
    $windowCodes = [
        $google2fa->oathTotp($secret, $currentTimestamp - 1),
        $currentCode,
        $nextCode,
    ];
    $invalidCode = collect(['000000', '000001', '000002', '000003'])
        ->first(static fn (string $candidate): bool => ! in_array($candidate, $windowCodes, true)) ?? '999999';

    $user = User::factory()->withRole(UserRole::SuperAdmin)->create([
        'two_factor_secret' => Crypt::encrypt($secret),
        'two_factor_recovery_codes' => Crypt::encrypt(json_encode(['recovery-code-1'])),
        'two_factor_confirmed_at' => now(),
    ]);

    // Step 1: Invalid TOTP rejected and logged
    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->post(route('two-factor.login.store'), [
        'code' => $invalidCode,
    ])->assertSessionHasErrors('code');

    $failedAudit = AuditLog::query()
        ->where('event', 'auth.two_factor_challenge_failed')
        ->where('subject_id', $user->id)
        ->first();

    expect($failedAudit)->not->toBeNull()
        ->and($failedAudit?->category)->toBe(AuditCategory::Auth)
        ->and($failedAudit?->metadata)->toBe(['method' => 'totp']);

    // Step 2: Valid current TOTP accepted first time
    $this->post(route('two-factor.login.store'), [
        'code' => $currentCode,
    ])->assertRedirect();

    $this->assertAuthenticatedAs($user);
    $this->post(route('logout'));

    // Step 3: Replaying the exact same TOTP code is rejected
    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->post(route('two-factor.login.store'), [
        'code' => $currentCode,
    ])->assertSessionHasErrors('code');
    $this->assertGuest();

    // Step 4: Next TOTP step code is accepted
    $this->post(route('two-factor.login.store'), [
        'code' => $nextCode,
    ])->assertRedirect();

    $this->assertAuthenticatedAs($user);
})->group('T-AU-33');

test('eight recovery codes are generated and each recovery code can only be used once', function (): void {
    $admin = User::factory()->withRole(UserRole::CinemaAdmin)->create();

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('two-factor.enable'));

    $secret = Crypt::decrypt((string) $admin->refresh()->two_factor_secret);

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('two-factor.confirm'), [
            'code' => app(Google2FA::class)->getCurrentOtp($secret),
        ]);

    $recoveryCodes = $admin->refresh()->recoveryCodes();
    expect($recoveryCodes)->toHaveCount(8);

    $firstRecoveryCode = (string) $recoveryCodes[0];

    Auth::guard('web')->logout();
    session()->invalidate();
    Auth::forgetGuards();

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->post(route('two-factor.login.store'), [
        'recovery_code' => $firstRecoveryCode,
    ])->assertRedirect();

    $this->assertAuthenticatedAs($admin);
    expect($admin->refresh()->recoveryCodes())->not->toContain($firstRecoveryCode);

    $audit = AuditLog::query()
        ->where('event', 'auth.two_factor_recovery_used')
        ->where('actor_user_id', $admin->id)
        ->first();
    expect($audit)->not->toBeNull()
        ->and($audit?->metadata)->toBeNull();

    // Second attempt with used recovery code fails
    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->post(route('two-factor.login.store'), [
        'recovery_code' => $firstRecoveryCode,
    ])->assertSessionHasErrors('recovery_code');

    $this->assertGuest();
})->group('T-AU-34');

test('two-factor challenge enforces per-session and per-account rate limits', function (): void {
    $google2fa = app(Google2FA::class);
    $secret = $google2fa->generateSecretKey();
    $timestamp = $google2fa->getTimestamp();
    $windowCodes = [
        $google2fa->oathTotp($secret, $timestamp - 1),
        $google2fa->oathTotp($secret, $timestamp),
        $google2fa->oathTotp($secret, $timestamp + 1),
    ];
    $invalidCode = collect(['000000', '000001', '000002', '000003'])
        ->first(static fn (string $candidate): bool => ! in_array($candidate, $windowCodes, true)) ?? '999999';

    $admin = User::factory()->withRole(UserRole::CinemaAdmin)->create([
        'two_factor_secret' => Crypt::encrypt($secret),
        'two_factor_recovery_codes' => Crypt::encrypt(json_encode(['recovery-code-1'])),
        'two_factor_confirmed_at' => now(),
    ]);
    $sessionCookieName = (string) config('session.cookie');

    // Session 1: 5 failures allowed, 6th triggers per-session 5/minute limiter
    $login1 = $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ]);
    $login1->assertRedirect(route('two-factor.login'));

    $session1Id = $login1->getCookie($sessionCookieName)?->getValue();
    expect($session1Id)->not->toBeNull();

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->withCookie($sessionCookieName, (string) $session1Id)
            ->post(route('two-factor.login.store'), ['code' => $invalidCode])
            ->assertSessionHasErrors('code');
    }

    $this->withCookie($sessionCookieName, (string) $session1Id)
        ->post(route('two-factor.login.store'), ['code' => $invalidCode])
        ->assertTooManyRequests();

    // Session 2: fresh session reaches 10 total attempts on the account within 1 hour
    $this->flushSession();
    $this->defaultCookies = [];

    $login2 = $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ]);
    $login2->assertRedirect(route('two-factor.login'));

    $session2Id = $login2->getCookie($sessionCookieName)?->getValue();
    expect($session2Id)->not->toBeNull()->and($session2Id)->not->toBe($session1Id);

    for ($attempt = 6; $attempt <= 10; $attempt++) {
        $this->withCookie($sessionCookieName, (string) $session2Id)
            ->post(route('two-factor.login.store'), ['code' => $invalidCode])
            ->assertSessionHasErrors('code');
    }

    // Session 3: 11th attempt across sessions triggers per-account 10/hour limiter
    $this->flushSession();
    $this->defaultCookies = [];

    $login3 = $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ]);
    $login3->assertRedirect(route('two-factor.login'));

    $session3Id = $login3->getCookie($sessionCookieName)?->getValue();
    expect($session3Id)->not->toBeNull();

    $this->withCookie($sessionCookieName, (string) $session3Id)
        ->post(route('two-factor.login.store'), ['code' => $invalidCode])
        ->assertTooManyRequests();
})->group('T-AU-35');

test('disabling 2fa requires recent password confirmation within 900 seconds and revokes other sessions', function (): void {
    $admin = User::factory()->withRole(UserRole::CinemaAdmin)->withTwoFactor()->create();

    $this->actingAs($admin)
        ->delete(route('two-factor.disable'))
        ->assertRedirect(route('password.confirm'));

    $this->actingAs($admin)
        ->deleteJson(route('two-factor.disable'))
        ->assertStatus(423);

    expect($admin->refresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();

    // Expired confirmation (901 seconds ago) is also rejected
    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => now()->subSeconds(901)->getTimestamp()])
        ->delete(route('two-factor.disable'))
        ->assertRedirect(route('password.confirm'));

    // Fresh confirmation succeeds and logs audit
    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->delete(route('two-factor.disable'))
        ->assertRedirect();

    expect($admin->refresh()->hasEnabledTwoFactorAuthentication())->toBeFalse()
        ->and($admin->two_factor_secret)->toBeNull();

    expect(AuditLog::query()
        ->where('event', 'auth.two_factor_disabled')
        ->where('actor_user_id', $admin->id)
        ->exists())->toBeTrue();
})->group('T-AU-36');

test('super admin can reset another staff 2fa with password confirmation and artisan command provides recovery', function (): void {
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $targetAdmin = User::factory()->withRole(UserRole::CinemaAdmin)->withTwoFactor()->create();
    $otherCinemaAdmin = User::factory()->withRole(UserRole::CinemaAdmin)->withTwoFactor()->create();
    $customer = User::factory()->withTwoFactor()->create();

    // Requires password confirmation
    $this->actingAs($superAdmin)
        ->post(route('admin.staff.reset-2fa', ['user' => $targetAdmin->ulid]))
        ->assertRedirect(route('password.confirm'));

    // Non-super-admin is denied and audited
    $this->actingAs($otherCinemaAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.staff.reset-2fa', ['user' => $targetAdmin->ulid]))
        ->assertForbidden();

    expect(AuditLog::query()
        ->where('event', 'security.access_denied')
        ->where('actor_user_id', $otherCinemaAdmin->id)
        ->exists())->toBeTrue();

    // Cannot reset own 2FA via admin endpoint, and customer target returns 404
    $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.staff.reset-2fa', ['user' => $superAdmin->ulid]))
        ->assertForbidden();

    $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.staff.reset-2fa', ['user' => $customer->ulid]))
        ->assertNotFound();

    // Super Admin resets target staff 2FA
    $this->actingAs($superAdmin)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('admin.staff.reset-2fa', ['user' => $targetAdmin->ulid]))
        ->assertRedirect();

    $targetAdmin->refresh();
    expect($targetAdmin->hasEnabledTwoFactorAuthentication())->toBeFalse()
        ->and($targetAdmin->two_factor_secret)->toBeNull();

    $adminAudit = AuditLog::query()
        ->where('event', 'auth.two_factor_reset_by_admin')
        ->where('actor_user_id', $superAdmin->id)
        ->where('subject_id', $targetAdmin->id)
        ->first();
    expect($adminAudit)->not->toBeNull()
        ->and($adminAudit?->metadata)->toEqual([
            'via' => 'admin_panel',
            'target_ulid' => $targetAdmin->ulid,
        ]);

    // Target admin forced back to 2FA setup on next login
    Auth::guard('web')->logout();
    session()->invalidate();
    Auth::forgetGuards();

    $this->post(route('login.store'), [
        'email' => $targetAdmin->email,
        'password' => 'password',
    ])->assertRedirect(route('settings.two-factor.show', absolute: false));

    // Artisan recovery resets super admin 2FA
    $this->artisan('richie:reset-2fa', ['email' => $superAdmin->email])
        ->assertSuccessful();

    expect($superAdmin->refresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
    expect(AuditLog::query()
        ->where('event', 'auth.two_factor_reset_by_admin')
        ->where('subject_id', $superAdmin->id)
        ->whereNull('actor_user_id')
        ->exists())->toBeTrue();
})->group('T-AU-37');
