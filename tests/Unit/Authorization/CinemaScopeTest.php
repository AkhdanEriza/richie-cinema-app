<?php

declare(strict_types=1);

use App\Authorization\CinemaScope;
use App\Authorization\MissingCinemaAssignment;
use App\Enums\UserRole;
use App\Models\User;

it('builds all and single-cinema scopes and checks cinema access', function (): void {
    $all = CinemaScope::all();
    $single = CinemaScope::cinema(5);

    expect($all->isAll())->toBeTrue()
        ->and($all->cinemaId())->toBeNull()
        ->and($all->allowsCinema(1))->toBeTrue()
        ->and($all->allowsCinema(0))->toBeFalse()
        ->and($single->isAll())->toBeFalse()
        ->and($single->cinemaId())->toBe(5)
        ->and($single->allowsCinema(5))->toBeTrue()
        ->and($single->allowsCinema(6))->toBeFalse()
        ->and($single->allowsCinema(-1))->toBeFalse();
})->group('T-AZ-27');

it('rejects non-positive cinema ids', function (int $invalidId): void {
    expect(fn (): CinemaScope => CinemaScope::cinema($invalidId))
        ->toThrow(InvalidArgumentException::class);
})->with([0, -1, -99])->group('T-AZ-27');

it('resolves scope for super admin, assigned staff, and rejects unassigned staff or customers', function (): void {
    $superAdmin = (new User)->forceFill(['role' => UserRole::SuperAdmin]);

    $cinemaAdmin = (new User)->forceFill(['role' => UserRole::CinemaAdmin]);
    $cinemaAdmin->setRelation('cinemaStaff', (object) ['cinema_id' => 7]);

    $validator = (new User)->forceFill(['role' => UserRole::Validator]);
    $validator->setRelation('cinemaStaff', (object) ['cinema_id' => 12]);

    $unassignedAdmin = (new User)->forceFill(['role' => UserRole::CinemaAdmin]);
    $unassignedAdmin->setRelation('cinemaStaff', null);

    $unassignedValidator = (new User)->forceFill(['role' => UserRole::Validator]);
    $unassignedValidator->setRelation('cinemaStaff', null);

    $customer = (new User)->forceFill(['role' => UserRole::Customer]);

    expect(CinemaScope::for($superAdmin)->isAll())->toBeTrue()
        ->and(CinemaScope::for($cinemaAdmin)->cinemaId())->toBe(7)
        ->and(CinemaScope::for($validator)->cinemaId())->toBe(12)
        ->and(CinemaScope::forOrNull($superAdmin)?->isAll())->toBeTrue()
        ->and(CinemaScope::forOrNull($cinemaAdmin)?->cinemaId())->toBe(7)
        ->and(CinemaScope::forOrNull($unassignedAdmin))->toBeNull()
        ->and(CinemaScope::forOrNull($unassignedValidator))->toBeNull()
        ->and(CinemaScope::forOrNull($customer))->toBeNull();

    expect(fn (): CinemaScope => CinemaScope::for($unassignedAdmin))
        ->toThrow(MissingCinemaAssignment::class);
    expect(fn (): CinemaScope => CinemaScope::for($unassignedValidator))
        ->toThrow(MissingCinemaAssignment::class);
    expect(fn (): CinemaScope => CinemaScope::for($customer))
        ->toThrow(MissingCinemaAssignment::class);
})->group('T-AZ-27');
