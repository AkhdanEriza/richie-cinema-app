<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use App\Notifications\ResetPasswordNotification;
use App\Support\AuditLogger;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Features;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    $this->skipUnlessFortifyHas(Features::resetPasswords());
    Cache::flush();
});

test('reset password link screen can be rendered with no-store header', function (): void {
    $response = $this->get(route('password.request'));

    $response->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('password reset request returns identical neutral response for existing and non-existing email and obeys rate limit', function (): void {
    Notification::fake();

    $user = User::factory()->create([
        'email' => 'ada@example.com',
    ]);

    $existingResponse = $this->withServerVariables(['REMOTE_ADDR' => '10.90.0.1'])
        ->from(route('password.request'))
        ->post(route('password.email'), ['email' => 'Ada@Example.com']);

    $existingResponse->assertSessionHasNoErrors();
    expect($existingResponse->getSession()->get('status'))->toBe(__('passwords.sent'));

    $missingResponse = $this->withServerVariables(['REMOTE_ADDR' => '10.90.0.2'])
        ->from(route('password.request'))
        ->post(route('password.email'), ['email' => 'tidak-ada@example.com']);

    $missingResponse->assertSessionHasNoErrors();
    expect($missingResponse->getStatusCode())->toBe($existingResponse->getStatusCode())
        ->and($missingResponse->headers->get('Location'))->toBe($existingResponse->headers->get('Location'))
        ->and($missingResponse->getSession()->get('status'))->toBe(__('passwords.sent'));

    Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
    Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification): bool {
        return $notification instanceof ShouldQueue;
    });
    Notification::assertCount(1);

    $auditLogger = app(AuditLogger::class);
    $audits = AuditLog::query()
        ->where('event', 'auth.password_reset_requested')
        ->orderBy('id')
        ->get();

    expect($audits)->toHaveCount(2)
        ->and($audits[0]->category)->toBe(AuditCategory::Auth)
        ->and($audits[0]->metadata)->toBe([
            'email_hmac' => $auditLogger->emailHmac('ada@example.com'),
        ])
        ->and($audits[1]->metadata)->toBe([
            'email_hmac' => $auditLogger->emailHmac('tidak-ada@example.com'),
        ]);

    $throttled = $this->withServerVariables(['REMOTE_ADDR' => '10.90.0.1'])
        ->from(route('password.request'))
        ->post(route('password.email'), ['email' => 'ada@example.com']);

    $throttled->assertTooManyRequests();
})->group('T-AU-28');

test('reset password screen can be rendered', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification): bool {
        $response = $this->get(route('password.reset', $notification->token));

        $response->assertOk();
        expect($response->headers->get('Cache-Control'))->toContain('no-store');

        return true;
    });
});

test('tampered, expired, reused, and weak reset requests are rejected', function (): void {
    Notification::fake();

    $user = User::factory()->create([
        'name' => 'Budi Santoso',
        'email' => 'budi.reset@example.com',
    ]);

    $token = Password::broker()->createToken($user);

    // Tampered token rejected
    $this->withServerVariables(['REMOTE_ADDR' => '10.91.0.1'])
        ->post(route('password.update'), [
            'token' => 'tampered-token-value',
            'email' => $user->email,
            'password' => 'kalimat rahasia baru sekali',
            'password_confirmation' => 'kalimat rahasia baru sekali',
        ])
        ->assertSessionHasErrors('email');

    // Weak or identity-containing password rejected while token stays valid for valid fix
    $this->withServerVariables(['REMOTE_ADDR' => '10.91.0.2'])
        ->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'pendek123',
            'password_confirmation' => 'pendek123',
        ])
        ->assertSessionHasErrors('password');

    $this->withServerVariables(['REMOTE_ADDR' => '10.91.0.3'])
        ->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'budi santoso rahasia',
            'password_confirmation' => 'budi santoso rahasia',
        ])
        ->assertSessionHasErrors('password');

    // Valid reset succeeds once, then reusing same token fails
    $this->withServerVariables(['REMOTE_ADDR' => '10.91.0.4'])
        ->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'kopi hangat pagi hari',
            'password_confirmation' => 'kopi hangat pagi hari',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));

    $this->withServerVariables(['REMOTE_ADDR' => '10.91.0.5'])
        ->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'teh hangat sore hari',
            'password_confirmation' => 'teh hangat sore hari',
        ])
        ->assertSessionHasErrors('email');

    // Expired token rejected after 61 minutes
    $expiredUser = User::factory()->create();
    $expiredToken = Password::broker()->createToken($expiredUser);

    $this->travel(61)->minutes();

    $this->withServerVariables(['REMOTE_ADDR' => '10.91.0.6'])
        ->post(route('password.update'), [
            'token' => $expiredToken,
            'email' => $expiredUser->email,
            'password' => 'awan cerah di cikarang',
            'password_confirmation' => 'awan cerah di cikarang',
        ])
        ->assertSessionHasErrors('email');
})->group('T-AU-29');

test('successful reset deletes token, revokes active sessions, sends email, preserves 2fa and lock state', function (): void {
    Notification::fake();

    $google2fa = app(Google2FA::class);
    $secret = $google2fa->generateSecretKey();

    $user = User::factory()->create([
        'email' => 'reset2fa@example.com',
        'remember_token' => 'old-remember-token-value',
        'two_factor_secret' => encrypt($secret),
        'two_factor_recovery_codes' => encrypt(json_encode(['code-one', 'code-two'])),
        'two_factor_confirmed_at' => now(),
    ]);

    // Establish an active session before password reset
    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->post(route('two-factor.login.store'), [
        'code' => $google2fa->getCurrentOtp($secret),
    ]);
    $this->assertAuthenticatedAs($user);

    // Capture the authenticated session payload so we can simulate another active device after reset
    $existingSessionIssuedAtMs = session()->get('auth.session_issued_at_ms');
    $existingPasswordHash = session()->get('password_hash_web');

    // Separate client context resets password as guest
    $token = Password::broker()->createToken($user);
    expect(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeTrue();

    Auth::guard('web')->logout();
    session()->invalidate();
    Auth::forgetGuards();

    $tokenBeforeReset = $user->refresh()->remember_token;
    expect($tokenBeforeReset)->not->toBeNull();

    $resetResponse = $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'mentari pagi di cikarang',
        'password_confirmation' => 'mentari pagi di cikarang',
    ]);

    $resetResponse
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));

    $user->refresh();

    expect(Hash::check('mentari pagi di cikarang', (string) $user->password))->toBeTrue()
        ->and($user->remember_token)->not->toBe($tokenBeforeReset)
        ->and(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeFalse()
        ->and($user->hasEnabledTwoFactorAuthentication())->toBeTrue();

    // Token revocation & PasswordChangedNotification + AuditLog
    Notification::assertSentTo($user, PasswordChangedNotification::class, function (PasswordChangedNotification $notification): bool {
        return $notification instanceof ShouldQueue && $notification->reason === 'reset';
    });

    $audit = AuditLog::query()
        ->where('event', 'auth.password_reset_completed')
        ->where('actor_user_id', $user->id)
        ->first();
    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Auth);

    // Other device session created prior to reset is rejected immediately
    Auth::forgetGuards();
    $this->actingAs($user)
        ->withSession([
            'auth.logged_in_at' => now()->subMinute()->getTimestamp(),
            'auth.last_activity_at' => now()->getTimestamp(),
            'auth.session_issued_at_ms' => is_int($existingSessionIssuedAtMs) ? $existingSessionIssuedAtMs : now()->subSeconds(5)->getTimestampMs(),
            'password_hash_web' => $existingPasswordHash,
        ])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));
    $this->assertGuest();

    // Next login with new password STILL requires 2FA challenge
    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'mentari pagi di cikarang',
    ])->assertRedirect(route('two-factor.login'));

    // Locked account stays locked even after password reset
    $lockedUser = User::factory()->locked()->create([
        'email' => 'terkunci-reset@example.com',
    ]);
    $lockedToken = Password::broker()->createToken($lockedUser);

    $this->post(route('password.update'), [
        'token' => $lockedToken,
        'email' => $lockedUser->email,
        'password' => 'hujan sore di cikarang',
        'password_confirmation' => 'hujan sore di cikarang',
    ])->assertRedirect(route('login'));

    expect($lockedUser->refresh()->locked_at)->not->toBeNull();
})->group('T-AU-30');

test('failed password changed notification does not leave reset token reusable', function (): void {
    $user = User::factory()->create([
        'email' => 'notif-gagal@example.com',
    ]);

    $token = Password::broker()->createToken($user);

    Notification::swap(new class implements NotificationDispatcher
    {
        public function send(mixed $notifiables, mixed $notification): void
        {
            throw new RuntimeException('Queue unavailable');
        }

        public function sendNow(mixed $notifiables, mixed $notification, ?array $channels = null): void
        {
            $this->send($notifiables, $notification);
        }
    });

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'senja cerah di cikarang',
        'password_confirmation' => 'senja cerah di cikarang',
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));

    expect(Hash::check('senja cerah di cikarang', (string) $user->refresh()->password))->toBeTrue()
        ->and(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeFalse();

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'bintang cerah di cikarang',
        'password_confirmation' => 'bintang cerah di cikarang',
    ])->assertSessionHasErrors('email');
})->group('T-AU-29');
