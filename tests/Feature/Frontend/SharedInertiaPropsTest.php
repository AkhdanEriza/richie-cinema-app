<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guest receives shared app metadata, flash contract, server_now, and null auth user', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', null)
            ->has('flash', fn (Assert $flash) => $flash
                ->hasAll(['success', 'error', 'info', 'conflicts'])
            )
            ->has('app', fn (Assert $app) => $app
                ->hasAll(['name', 'demo_mode', 'payment_simulation', 'locale'])
            )
            ->where('server_now', fn (mixed $value): bool => is_string($value) && str_ends_with($value, '+00:00') || (is_string($value) && str_ends_with($value, 'Z')))
        );
})->group('T-FE-16');

test('authenticated user shared props omit internal id, email, secrets, and status columns', function (): void {
    $customer = User::factory()->create([
        'name' => 'Maya Putri',
        'email' => 'maya.rahasia@example.com',
        'role' => UserRole::Customer,
    ]);

    $this->actingAs($customer)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.name', 'Maya Putri')
            ->where('auth.user.role', UserRole::Customer->value)
            ->where('auth.user.email_verified', true)
            ->where('auth.user.two_factor_enabled', false)
            ->missing('auth.user.id')
            ->missing('auth.user.ulid')
            ->missing('auth.user.email')
            ->missing('auth.user.password')
            ->missing('auth.user.two_factor_secret')
            ->missing('auth.user.two_factor_recovery_codes')
            ->missing('auth.user.remember_token')
            ->missing('auth.user.locked_at')
        );

    $this->actingAs($customer)
        ->get(route('settings.profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('profile.name', 'Maya Putri')
            ->where('profile.email', 'maya.rahasia@example.com')
            ->where('profile.email_verified', true)
            ->missing('auth.user.id')
            ->missing('auth.user.email')
        );
})->group('T-FE-16');
