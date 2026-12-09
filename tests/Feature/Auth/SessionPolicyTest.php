<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Cookie;

beforeEach(function (): void {
    Cache::flush();
});

test('idle timeout expires staff sessions after 30 minutes and customer sessions after 120 minutes', function (): void {
    $staff = User::factory()->withRole(UserRole::Validator)->create();

    $this->post(route('login.store'), [
        'email' => $staff->email,
        'password' => 'password',
    ]);

    $this->travel(29)->minutes();
    $this->get(route('settings.profile.edit'))->assertOk();

    $this->travel(31)->minutes();
    $this->get(route('settings.profile.edit'))->assertRedirect(route('login'));
    $this->assertGuest();

    $customer = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $customer->email,
        'password' => 'password',
    ]);

    $this->travel(119)->minutes();
    $this->get(route('dashboard'))->assertOk();

    $this->travel(121)->minutes();
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
})->group('T-AU-17');

test('absolute timeout expires staff session after 12 hours even with activity and customer session without remember after 24 hours', function (): void {
    $staff = User::factory()->withRole(UserRole::Validator)->create();

    $this->post(route('login.store'), [
        'email' => $staff->email,
        'password' => 'password',
    ]);

    for ($step = 1; $step <= 36; $step++) {
        $this->travel(20)->minutes();
        $this->get(route('settings.profile.edit'))->assertOk();
    }

    $this->travel(5)->minutes();
    $this->get(route('settings.profile.edit'))->assertRedirect(route('login'));
    $this->assertGuest();

    $customer = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $customer->email,
        'password' => 'password',
    ]);

    for ($step = 1; $step <= 24; $step++) {
        $this->travel(60)->minutes();
        $this->get(route('dashboard'))->assertOk();
    }

    $this->travel(2)->minutes();
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
})->group('T-AU-18');

test('session cookie uses __Host- prefix and secure attributes under production config', function (): void {
    config([
        'session.cookie' => '__Host-richie_cinema_session',
        'session.secure' => true,
        'session.http_only' => true,
        'session.same_site' => 'lax',
        'session.path' => '/',
        'session.domain' => null,
    ]);

    $response = $this->get('https://127.0.0.1/login');

    $response->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('private')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');

    /** @var Cookie|null $sessionCookie */
    $sessionCookie = collect($response->headers->getCookies())
        ->first(static fn (Cookie $cookie): bool => $cookie->getName() === '__Host-richie_cinema_session');

    expect($sessionCookie)->not->toBeNull()
        ->and($sessionCookie?->isSecure())->toBeTrue()
        ->and($sessionCookie?->isHttpOnly())->toBeTrue()
        ->and($sessionCookie?->getSameSite())->toBe(Cookie::SAMESITE_LAX)
        ->and($sessionCookie?->getPath())->toBe('/')
        ->and($sessionCookie?->getDomain())->toBeNull();
})->group('T-AU-19');

test('active session is terminated on next request when account is locked by super admin', function (): void {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->get(route('dashboard'))->assertOk();

    $user->forceFill(['locked_at' => now()])->save();
    Auth::forgetGuards();

    $response = $this->get(route('dashboard'));

    $response->assertRedirect(route('login'));
    $this->assertGuest();

    expect(AuditLog::query()->where('event', 'auth.login_succeeded')->where('actor_user_id', $user->id)->exists())->toBeTrue();
})->group('T-AU-22');
