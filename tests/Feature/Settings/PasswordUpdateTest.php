<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

beforeEach(function (): void {
    Cache::flush();
});

test('password settings page requires password confirmation within 900 seconds', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('settings.password.edit'))
        ->assertRedirect(route('password.confirm'));

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->get(route('settings.password.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Password')
            ->has('passwordRules'),
        );

    $this->travel(901)->seconds();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->subSeconds(901)->getTimestamp()])
        ->get(route('settings.password.edit'))
        ->assertRedirect(route('password.confirm'));
});

test('two-factor settings page renders without password confirmation on view', function (): void {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('settings.two-factor.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/TwoFactor')
            ->where('canManageTwoFactor', true)
            ->where('twoFactorEnabled', false),
        );
});

test('password update revokes other device sessions, rotates remember token, audits, and notifies owner', function (): void {
    Notification::fake();

    $user = User::factory()->create([
        'name' => 'Rina Kartika',
        'email' => 'rina@example.com',
        'remember_token' => 'device-remember-token-initial',
    ]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $deviceAIssuedAtMs = session()->get('auth.session_issued_at_ms');
    $deviceAPasswordHash = session()->get('password_hash_web');

    $this->travel(50)->milliseconds();

    $response = $this
        ->from(route('settings.password.edit'))
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->put(route('settings.password.update'), [
            'current_password' => 'password',
            'password' => 'bintang malam di cikarang',
            'password_confirmation' => 'bintang malam di cikarang',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('settings.password.edit'));

    $user->refresh();

    expect(Hash::check('bintang malam di cikarang', (string) $user->password))->toBeTrue()
        ->and($user->remember_token)->not->toBe('device-remember-token-initial');

    // Device A remains authenticated on next request
    $this->get(route('settings.profile.edit'))->assertOk();

    Notification::assertSentToTimes($user, PasswordChangedNotification::class, 1);
    Notification::assertSentTo($user, PasswordChangedNotification::class, function (PasswordChangedNotification $notification): bool {
        return $notification instanceof ShouldQueue && $notification->reason === 'changed';
    });

    $audit = AuditLog::query()
        ->where('event', 'auth.password_changed')
        ->where('actor_user_id', $user->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Auth);

    // Device B holding pre-change session timestamp & hash is invalidated on next request
    Auth::forgetGuards();
    $this->actingAs($user)
        ->withSession([
            'auth.logged_in_at' => now()->subMinutes(5)->getTimestamp(),
            'auth.last_activity_at' => now()->getTimestamp(),
            'auth.session_issued_at_ms' => is_int($deviceAIssuedAtMs) ? $deviceAIssuedAtMs : now()->subSeconds(10)->getTimestampMs(),
            'password_hash_web' => $deviceAPasswordHash,
        ])
        ->get(route('settings.profile.edit'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
})->group('T-AU-21');

test('password update rejects wrong current password, identical new password, and weak passwords', function (): void {
    $user = User::factory()->create([
        'name' => 'Dewi Lestari',
        'email' => 'dewi@example.com',
        'password' => 'password lama panjang sekali',
    ]);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->from(route('settings.password.edit'))
        ->put(route('settings.password.update'), [
            'current_password' => 'salah-sekali-ini',
            'password' => 'password baru aman banget',
            'password_confirmation' => 'password baru aman banget',
        ])
        ->assertSessionHasErrors('current_password');

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->from(route('settings.password.edit'))
        ->put(route('settings.password.update'), [
            'current_password' => 'password lama panjang sekali',
            'password' => 'password lama panjang sekali',
            'password_confirmation' => 'password lama panjang sekali',
        ])
        ->assertSessionHasErrors('password');

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->from(route('settings.password.edit'))
        ->put(route('settings.password.update'), [
            'current_password' => 'password lama panjang sekali',
            'password' => 'dewi lestari panjang sekali',
            'password_confirmation' => 'dewi lestari panjang sekali',
        ])
        ->assertSessionHasErrors('password');

    expect(Hash::check('password lama panjang sekali', (string) $user->refresh()->password))->toBeTrue();
});
