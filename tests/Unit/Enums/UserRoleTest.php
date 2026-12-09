<?php

declare(strict_types=1);

use App\Enums\AuditCategory;
use App\Enums\UserRole;

it('defines expected user role backing values and policy flags', function (
    UserRole $role,
    string $expectedValue,
    bool $expectedStaff,
    bool $expectedTwoFactor,
    bool $expectedRememberMe,
    bool $expectedSocialLogin,
): void {
    expect($role->value)->toBe($expectedValue)
        ->and($role->isStaff())->toBe($expectedStaff)
        ->and($role->requiresTwoFactor())->toBe($expectedTwoFactor)
        ->and($role->allowsRememberMe())->toBe($expectedRememberMe)
        ->and($role->allowsSocialLogin())->toBe($expectedSocialLogin);
})->with([
    'customer' => [UserRole::Customer, 'customer', false, false, true, true],
    'validator' => [UserRole::Validator, 'validator', true, false, false, false],
    'cinema_admin' => [UserRole::CinemaAdmin, 'cinema_admin', true, true, false, false],
    'super_admin' => [UserRole::SuperAdmin, 'super_admin', true, true, false, false],
]);

it('defines expected audit category backing values', function (): void {
    expect(array_map(static fn (AuditCategory $category): string => $category->value, AuditCategory::cases()))
        ->toBe(['auth', 'data', 'security', 'payment']);
});
