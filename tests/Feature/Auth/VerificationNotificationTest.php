<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;

beforeEach(function (): void {
    $this->skipUnlessFortifyHas(Features::emailVerification());
    Cache::flush();
});

test('sends verification notification for authenticated unverified user', function (): void {
    Notification::fake();

    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->post(route('verification.send'))
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('status', 'verification-link-sent');

    Notification::assertSentTo($user, VerifyEmailNotification::class);
})->group('T-AU-26');

test('does not send verification notification if email is already verified', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('verification.send'))
        ->assertRedirect(route('dashboard', absolute: false));

    Notification::assertNothingSent();
});

test('guest resend verification returns neutral status and limits excessive requests per email and per ip', function (): void {
    Notification::fake();

    $unverified = User::factory()->unverified()->create([
        'email' => 'ulang@example.com',
    ]);

    $this->withServerVariables(['REMOTE_ADDR' => '10.40.0.1'])
        ->post(route('verification.send'), ['email' => 'ulang@example.com'])
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('status', 'verification-link-sent');

    Notification::assertSentToTimes($unverified, VerifyEmailNotification::class, 1);

    $emailLimited = $this->withServerVariables(['REMOTE_ADDR' => '10.40.0.2'])
        ->post(route('verification.send'), ['email' => 'ulang@example.com']);

    $emailLimited->assertTooManyRequests();
    expect($emailLimited->headers->has('Retry-After'))->toBeTrue();

    for ($i = 1; $i <= 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.40.0.50'])
            ->post(route('verification.send'), ['email' => "tidak-ada-{$i}@example.com"])
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('status', 'verification-link-sent');
    }

    Notification::assertSentToTimes($unverified, VerifyEmailNotification::class, 1);

    $ipLimited = $this->withServerVariables(['REMOTE_ADDR' => '10.40.0.50'])
        ->post(route('verification.send'), ['email' => 'tidak-ada-6@example.com']);

    $ipLimited->assertTooManyRequests();
    expect($ipLimited->headers->has('Retry-After'))->toBeTrue();
})->group('T-AU-26');
