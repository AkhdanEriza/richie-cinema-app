<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\RegistrationAttemptNotice;
use App\Notifications\VerifyEmailNotification;
use App\Support\AuditLogger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;

beforeEach(function (): void {
    $this->skipUnlessFortifyHas(Features::registration());
    Cache::flush();
});

test('registration screen can be rendered', function (): void {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register with neutral response, queued verification, audit log, and no auto-login', function (): void {
    Notification::fake();

    $response = $this->post(route('register.store'), [
        'name' => '  Budi   Santoso  ',
        'email' => 'Budi@Example.COM',
        'password' => 'rahasia aman banget',
        'password_confirmation' => 'rahasia aman banget',
    ]);

    $this->assertGuest();
    $response
        ->assertRedirect(route('verification.notice', absolute: false))
        ->assertSessionHas('status', RegisteredUserController::NEUTRAL_STATUS);

    $user = User::query()->where('email', 'budi@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user?->name)->toBe('Budi Santoso')
        ->and($user?->role)->toBe(UserRole::Customer)
        ->and($user?->email_verified_at)->toBeNull();

    Notification::assertSentTo($user, VerifyEmailNotification::class, function (VerifyEmailNotification $notification): bool {
        return $notification instanceof ShouldQueue;
    });

    $audit = AuditLog::query()
        ->where('event', 'auth.registered')
        ->where('actor_user_id', $user?->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Auth)
        ->and($audit?->metadata)->toBe([
            'email_hmac' => app(AuditLogger::class)->emailHmac('budi@example.com'),
        ]);
})->group('T-AU-01');

test('registering with an existing email returns identical neutral response and notifies account owner', function (): void {
    Notification::fake();

    $existing = User::factory()->create([
        'email' => 'terdaftar@example.com',
    ]);

    $response = $this->post(route('register.store'), [
        'name' => 'Pengguna Lain',
        'email' => 'TERDAFTAR@example.com',
        'password' => 'kata sandi aman sekali',
        'password_confirmation' => 'kata sandi aman sekali',
    ]);

    $this->assertGuest();
    $response
        ->assertRedirect(route('verification.notice', absolute: false))
        ->assertSessionHas('status', RegisteredUserController::NEUTRAL_STATUS);

    expect(User::query()->count())->toBe(1);

    Notification::assertSentTo($existing, RegistrationAttemptNotice::class, function (RegistrationAttemptNotice $notification): bool {
        return $notification instanceof ShouldQueue;
    });
    Notification::assertNotSentTo($existing, VerifyEmailNotification::class);
})->group('T-AU-02');

test('registering with an existing email still runs password hashing and produces identical response structure', function (): void {
    Notification::fake();

    User::factory()->create([
        'email' => 'sama@example.com',
    ]);

    $newResponse = $this->withServerVariables(['REMOTE_ADDR' => '10.10.0.1'])
        ->post(route('register.store'), [
            'name' => 'Pengguna Baru',
            'email' => 'baru@example.com',
            'password' => 'kopi hangat sore hari',
            'password_confirmation' => 'kopi hangat sore hari',
        ]);

    $realHash = app('hash');
    $hashSpy = Mockery::mock($realHash);
    $this->app->instance('hash', $hashSpy);
    Hash::clearResolvedInstance('hash');

    $hashSpy->shouldReceive('make')
        ->once()
        ->with('kopi hangat sore hari')
        ->andReturnUsing(static fn (string $value, array $options = []): string => $realHash->make($value, $options));

    $existingResponse = $this->withServerVariables(['REMOTE_ADDR' => '10.10.0.2'])
        ->post(route('register.store'), [
            'name' => 'Pengguna Sama',
            'email' => 'sama@example.com',
            'password' => 'kopi hangat sore hari',
            'password_confirmation' => 'kopi hangat sore hari',
        ]);

    expect($existingResponse->getStatusCode())->toBe($newResponse->getStatusCode())
        ->and($existingResponse->headers->get('Location'))->toBe($newResponse->headers->get('Location'))
        ->and(session('status'))->toBe(RegisteredUserController::NEUTRAL_STATUS);
})->group('T-AU-03');

test('role and locked_at fields sent during registration are ignored', function (): void {
    Notification::fake();

    $this->post(route('register.store'), [
        'name' => 'Siti Aminah',
        'email' => 'siti@example.com',
        'password' => 'rahasia sangat aman',
        'password_confirmation' => 'rahasia sangat aman',
        'role' => UserRole::SuperAdmin->value,
        'locked_at' => now()->toIso8601String(),
    ])->assertRedirect(route('verification.notice', absolute: false));

    $user = User::query()->where('email', 'siti@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user?->role)->toBe(UserRole::Customer)
        ->and($user?->locked_at)->toBeNull();
})->group('T-AU-06');

test('registration enforces per-email and per-ip rate limits', function (): void {
    Notification::fake();

    for ($i = 1; $i <= 3; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.20.0.{$i}"])
            ->post(route('register.store'), [
                'name' => 'User Uji',
                'email' => 'batas@example.com',
                'password' => 'rahasia aman banget',
                'password_confirmation' => 'rahasia aman banget',
            ])
            ->assertRedirect(route('verification.notice', absolute: false));
    }

    $emailLimited = $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.99'])
        ->post(route('register.store'), [
            'name' => 'User Uji',
            'email' => 'batas@example.com',
            'password' => 'rahasia aman banget',
            'password_confirmation' => 'rahasia aman banget',
        ]);

    $emailLimited->assertTooManyRequests();
    expect($emailLimited->headers->has('Retry-After'))->toBeTrue();

    for ($i = 1; $i <= 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.30.0.1'])
            ->post(route('register.store'), [
                'name' => 'User IP',
                'email' => "ip-{$i}@example.com",
                'password' => 'rahasia aman banget',
                'password_confirmation' => 'rahasia aman banget',
            ])
            ->assertRedirect(route('verification.notice', absolute: false));
    }

    $ipLimited = $this->withServerVariables(['REMOTE_ADDR' => '10.30.0.1'])
        ->post(route('register.store'), [
            'name' => 'User IP',
            'email' => 'ip-6@example.com',
            'password' => 'rahasia aman banget',
            'password_confirmation' => 'rahasia aman banget',
        ]);

    $ipLimited->assertTooManyRequests();
    expect($ipLimited->headers->has('Retry-After'))->toBeTrue();
})->group('T-AU-01');
