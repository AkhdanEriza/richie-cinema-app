<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\EmailChangedNoticeNotification;
use App\Notifications\VerifyEmailNotification;
use App\Support\AuditLogger;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

test('profile page is displayed', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('settings.profile.edit'));

    $response->assertOk();
});

test('name can be updated without recent password confirmation while email change requires confirmation', function (): void {
    Notification::fake();

    $user = User::factory()->create([
        'name' => 'Nama Lama',
        'email' => 'tetap@example.com',
    ]);

    $this->actingAs($user)
        ->patch(route('settings.profile.update'), [
            'name' => '  Nama   Baru  ',
            'email' => $user->email,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('settings.profile.edit'));

    expect($user->refresh()->name)->toBe('Nama Baru')
        ->and($user->email_verified_at)->not->toBeNull();

    Notification::assertNothingSent();

    // Changing email without password confirmation is blocked
    $this->actingAs($user)
        ->patch(route('settings.profile.update'), [
            'name' => 'Nama Baru',
            'email' => 'baru@example.com',
        ])
        ->assertRedirect(route('password.confirm'));

    $this->actingAs($user)
        ->patchJson(route('settings.profile.update'), [
            'name' => 'Nama Baru',
            'email' => 'baru@example.com',
        ])
        ->assertStatus(423);

    expect($user->refresh()->email)->toBe('tetap@example.com');
});

test('profile email change verifies new email, notifies old email, and audits change after password confirmation', function (): void {
    Notification::fake();

    $user = User::factory()->create([
        'email' => 'lama@example.com',
    ]);

    $response = $this
        ->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->patch(route('settings.profile.update'), [
            'name' => 'Test User',
            'email' => 'baru@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('settings.profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User')
        ->and($user->email)->toBe('baru@example.com')
        ->and($user->email_verified_at)->toBeNull();

    Notification::assertSentTo($user, VerifyEmailNotification::class);
    Notification::assertSentOnDemand(
        EmailChangedNoticeNotification::class,
        function (EmailChangedNoticeNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool {
            return $channels === ['mail']
                && $notifiable->routeNotificationFor('mail') === 'lama@example.com';
        }
    );

    $auditLogger = app(AuditLogger::class);
    $audit = AuditLog::query()
        ->where('event', 'auth.email_changed')
        ->where('actor_user_id', $user->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Auth)
        ->and($audit?->metadata)->toEqual([
            'old_email_hmac' => $auditLogger->emailHmac('lama@example.com'),
            'new_email_hmac' => $auditLogger->emailHmac('baru@example.com'),
        ]);
});

test('email is stored in lowercase so the user can still log in', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $this
        ->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->patch(route('settings.profile.update'), [
            'name' => 'Test User',
            'email' => 'Test@Example.com',
        ])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->email)->toBe('test@example.com');

    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => 'Test@Example.com',
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
});

test('email must be unique regardless of case', function (): void {
    User::factory()->create(['email' => 'taken@example.com']);

    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->from(route('settings.profile.edit'))
        ->patch(route('settings.profile.update'), [
            'name' => 'Test User',
            'email' => 'Taken@Example.com',
        ]);

    $response
        ->assertSessionHasErrors('email')
        ->assertRedirect(route('settings.profile.edit'));
});
