<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\EmailVerificationUrl;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\Features;

beforeEach(function (): void {
    $this->skipUnlessFortifyHas(Features::emailVerification());
    Cache::flush();
});

test('email verification screen can be rendered for guests and unverified users', function (): void {
    $this->get(route('verification.notice'))->assertOk();

    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('verification.notice'))
        ->assertOk();
});

test('unverified users are blocked from verified routes until email is verified', function (): void {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('verification.notice'));

    $verificationUrl = app(EmailVerificationUrl::class)->generate($user);

    $this->actingAs($user)
        ->get($verificationUrl)
        ->assertRedirect(route('dashboard', absolute: false));

    expect($user->fresh()?->hasVerifiedEmail())->toBeTrue();

    $this->actingAs($user->fresh() ?? $user)
        ->get(route('dashboard'))
        ->assertOk();
})->group('T-AU-27');

test('guest can verify email using signed ulid link without active login session', function (): void {
    $user = User::factory()->unverified()->create();

    Event::fake([Verified::class]);

    $verificationUrl = app(EmailVerificationUrl::class)->generate($user);

    expect($verificationUrl)->toContain($user->ulid)
        ->and($verificationUrl)->not->toContain('/email/verify/'.$user->id.'/');

    $response = $this->get($verificationUrl);

    $this->assertGuest();
    Event::assertDispatched(Verified::class);

    expect($user->fresh()?->hasVerifiedEmail())->toBeTrue();
    $response->assertRedirect(route('login'));

    $audit = AuditLog::query()
        ->where('event', 'auth.email_verified')
        ->where('actor_user_id', $user->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Auth);
})->group('T-AU-25');

test('expired or tampered verification links are rejected', function (): void {
    $user = User::factory()->unverified()->create();

    Event::fake([Verified::class]);

    $validUrl = app(EmailVerificationUrl::class)->generate($user);

    $this->travel(61)->minutes();
    $this->get($validUrl)->assertForbidden();
    expect($user->fresh()?->hasVerifiedEmail())->toBeFalse();

    $this->travelBack();

    $tamperedHashUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['ulid' => $user->ulid, 'hash' => str_repeat('a', 64)],
    );
    $this->get($tamperedHashUrl)->assertForbidden();

    $tamperedUlidUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['ulid' => '01ar5z3z9z8z7z6z5z4z3z2z1z', 'hash' => app(EmailVerificationUrl::class)->hashForEmail($user->email)],
    );
    $this->get($tamperedUlidUrl)->assertForbidden();

    $tamperedSignatureUrl = $validUrl.'tamper';
    $this->get($tamperedSignatureUrl)->assertForbidden();

    Event::assertNotDispatched(Verified::class);
    expect($user->fresh()?->hasVerifiedEmail())->toBeFalse();
})->group('T-AU-25');

test('already verified user visiting verification link does not fire verified event again', function (): void {
    $user = User::factory()->create();

    Event::fake([Verified::class]);

    $verificationUrl = app(EmailVerificationUrl::class)->generate($user);

    $this->actingAs($user)
        ->get($verificationUrl)
        ->assertRedirect(route('dashboard', absolute: false).'?verified=1');

    Event::assertNotDispatched(Verified::class);
    expect($user->fresh()?->hasVerifiedEmail())->toBeTrue();
})->group('T-AU-25');

test('verified user is redirected to dashboard from verification prompt', function (): void {
    $user = User::factory()->create();

    Event::fake([Verified::class]);

    $this->actingAs($user)
        ->get(route('verification.notice'))
        ->assertRedirect(route('dashboard', absolute: false));

    Event::assertNotDispatched(Verified::class);
});
