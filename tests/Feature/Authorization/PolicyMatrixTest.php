<?php

declare(strict_types=1);

use App\Authorization\CinemaScope;
use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Policies\AuditLogPolicy;
use App\Policies\BookingPolicy;
use App\Policies\CinemaPolicy;
use App\Policies\FilmPolicy;
use App\Policies\PaymentAttemptPolicy;
use App\Policies\PricingRulePolicy;
use App\Policies\ReportPolicy;
use App\Policies\SeatPolicy;
use App\Policies\ShowtimePolicy;
use App\Policies\StudioPolicy;
use App\Policies\TicketPolicy;
use App\Policies\TicketValidationPolicy;
use App\Policies\UserPolicy;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>  $relations
 */
function makePolicySubject(array $attributes = [], array $relations = []): Model
{
    $model = new class extends Model {};
    $model->forceFill($attributes);

    foreach ($relations as $name => $related) {
        $model->setRelation($name, $related);
    }

    return $model;
}

function makeStaffActor(UserRole $role, ?int $cinemaId = null): User
{
    $user = User::factory()->withRole($role)->withTwoFactor()->create();
    $user->setRelation('cinemaStaff', $cinemaId !== null ? (object) ['cinema_id' => $cinemaId] : null);

    return $user;
}

it('defines all contracted policy classes and abilities without blanket true stubs', function (): void {
    $expectedAbilities = [
        FilmPolicy::class => ['viewAny', 'view', 'create', 'update', 'delete', 'restore'],
        CinemaPolicy::class => ['view', 'create', 'update', 'disable'],
        StudioPolicy::class => ['viewAny', 'view', 'create', 'update', 'delete'],
        SeatPolicy::class => ['viewAny', 'view', 'create', 'update', 'delete'],
        PricingRulePolicy::class => ['viewAny', 'update'],
        ShowtimePolicy::class => ['view', 'create', 'update', 'delete'],
        BookingPolicy::class => ['viewAny', 'viewAnyOwn', 'create', 'view', 'cancel'],
        PaymentAttemptPolicy::class => ['create', 'view'],
        TicketPolicy::class => ['view', 'renderQr', 'validate'],
        TicketValidationPolicy::class => ['viewAny'],
        UserPolicy::class => ['viewAny', 'view', 'create', 'update', 'lock', 'changeRole', 'resetTwoFactor'],
        AuditLogPolicy::class => ['viewAny', 'view'],
        ReportPolicy::class => ['viewSales', 'exportSales'],
    ];

    foreach ($expectedAbilities as $policyClass => $abilities) {
        expect(class_exists($policyClass))->toBeTrue();

        $reflection = new ReflectionClass($policyClass);
        expect($reflection->hasMethod('before'))->toBeFalse();

        foreach ($abilities as $ability) {
            expect($reflection->hasMethod($ability))->toBeTrue();
        }
    }

    $gate = app(GateContract::class);
    $gateReflection = new ReflectionObject($gate);

    if ($gateReflection->hasProperty('beforeCallbacks')) {
        expect($gateReflection->getProperty('beforeCallbacks')->getValue($gate))->toBeEmpty();
    }
})->group('T-AZ-18', 'T-AZ-19');

it('enforces the authorization policy matrix across all roles and scopes', function (): void {
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinemaAdmin = makeStaffActor(UserRole::CinemaAdmin, 1);
    $otherCinemaAdmin = makeStaffActor(UserRole::CinemaAdmin, 2);
    $unassignedAdmin = makeStaffActor(UserRole::CinemaAdmin, null);
    $validator = makeStaffActor(UserRole::Validator, 1);
    $otherValidator = makeStaffActor(UserRole::Validator, 2);
    $unassignedValidator = makeStaffActor(UserRole::Validator, null);
    $customer = User::factory()->create();
    $otherCustomer = User::factory()->create();
    $unverifiedCustomer = User::factory()->unverified()->create();

    $film = makePolicySubject(['id' => 1]);
    $cinemaOne = makePolicySubject(['id' => 1]);
    $cinemaTwo = makePolicySubject(['id' => 2]);
    $studioOne = makePolicySubject(['id' => 10, 'cinema_id' => 1]);
    $seatOne = makePolicySubject(['id' => 20], ['studio' => $studioOne]);
    $pricingOne = makePolicySubject(['id' => 30, 'cinema_id' => 1]);
    $showtimeOne = makePolicySubject(['id' => 40, 'cinema_id' => 1]);
    $bookingOwned = makePolicySubject(['id' => 50, 'user_id' => $customer->id, 'cinema_id' => 1]);
    $paymentOwned = makePolicySubject(['id' => 60], ['booking' => $bookingOwned]);
    $ticketOwned = makePolicySubject(['id' => 70, 'cinema_id' => 1], ['booking' => $bookingOwned]);
    $ticketSeatOwned = makePolicySubject(['id' => 71], ['booking' => $bookingOwned]);
    $ticketViaBookingSeat = makePolicySubject(['id' => 72], ['bookingSeat' => $ticketSeatOwned]);

    $filmPolicy = new FilmPolicy;
    expect($filmPolicy->viewAny(null))->toBeTrue()
        ->and($filmPolicy->view(null, $film))->toBeTrue()
        ->and($filmPolicy->create($superAdmin))->toBeTrue()
        ->and($filmPolicy->create($cinemaAdmin))->toBeFalse()
        ->and($filmPolicy->update($superAdmin, $film))->toBeTrue()
        ->and($filmPolicy->update($cinemaAdmin, $film))->toBeFalse()
        ->and($filmPolicy->delete($superAdmin, $film))->toBeTrue()
        ->and($filmPolicy->delete($validator, $film))->toBeFalse()
        ->and($filmPolicy->restore($superAdmin, $film))->toBeTrue()
        ->and($filmPolicy->restore($customer, $film))->toBeFalse();

    $cinemaPolicy = new CinemaPolicy;
    expect($cinemaPolicy->view(null, $cinemaOne))->toBeTrue()
        ->and($cinemaPolicy->create($superAdmin))->toBeTrue()
        ->and($cinemaPolicy->create($cinemaAdmin))->toBeFalse()
        ->and($cinemaPolicy->update($superAdmin, $cinemaTwo))->toBeTrue()
        ->and($cinemaPolicy->update($cinemaAdmin, $cinemaOne))->toBeTrue()
        ->and($cinemaPolicy->update($otherCinemaAdmin, $cinemaOne))->toBeFalse()
        ->and($cinemaPolicy->update($unassignedAdmin, $cinemaOne))->toBeFalse()
        ->and($cinemaPolicy->update($validator, $cinemaOne))->toBeFalse()
        ->and($cinemaPolicy->disable($superAdmin, $cinemaOne))->toBeTrue()
        ->and($cinemaPolicy->disable($cinemaAdmin, $cinemaOne))->toBeFalse();

    $studioPolicy = new StudioPolicy;
    expect($studioPolicy->viewAny($superAdmin))->toBeTrue()
        ->and($studioPolicy->viewAny($cinemaAdmin))->toBeTrue()
        ->and($studioPolicy->viewAny($unassignedAdmin))->toBeFalse()
        ->and($studioPolicy->viewAny($validator))->toBeFalse()
        ->and($studioPolicy->create($superAdmin, 2))->toBeTrue()
        ->and($studioPolicy->create($cinemaAdmin, 1))->toBeTrue()
        ->and($studioPolicy->create($cinemaAdmin, 2))->toBeFalse()
        ->and($studioPolicy->update($cinemaAdmin, $studioOne))->toBeTrue()
        ->and($studioPolicy->delete($otherCinemaAdmin, $studioOne))->toBeFalse();

    $seatPolicy = new SeatPolicy;
    expect($seatPolicy->viewAny($cinemaAdmin))->toBeTrue()
        ->and($seatPolicy->viewAny($customer))->toBeFalse()
        ->and($seatPolicy->create($cinemaAdmin, 1))->toBeTrue()
        ->and($seatPolicy->create($cinemaAdmin, 2))->toBeFalse()
        ->and($seatPolicy->view($cinemaAdmin, $seatOne))->toBeTrue()
        ->and($seatPolicy->update($otherCinemaAdmin, $seatOne))->toBeFalse()
        ->and($seatPolicy->delete($superAdmin, $seatOne))->toBeTrue();

    $pricingPolicy = new PricingRulePolicy;
    expect($pricingPolicy->viewAny($cinemaAdmin))->toBeTrue()
        ->and($pricingPolicy->viewAny($validator))->toBeFalse()
        ->and($pricingPolicy->update($superAdmin, $pricingOne))->toBeTrue()
        ->and($pricingPolicy->update($cinemaAdmin, $pricingOne))->toBeTrue()
        ->and($pricingPolicy->update($otherCinemaAdmin, $pricingOne))->toBeFalse();

    $showtimePolicy = new ShowtimePolicy;
    expect($showtimePolicy->view(null, $showtimeOne))->toBeTrue()
        ->and($showtimePolicy->create($cinemaAdmin, 1))->toBeTrue()
        ->and($showtimePolicy->create($otherCinemaAdmin, 1))->toBeFalse()
        ->and($showtimePolicy->update($superAdmin, $showtimeOne))->toBeTrue()
        ->and($showtimePolicy->delete($cinemaAdmin, $showtimeOne))->toBeTrue()
        ->and($showtimePolicy->delete($customer, $showtimeOne))->toBeFalse();

    $bookingPolicy = new BookingPolicy;
    expect($bookingPolicy->viewAny($superAdmin))->toBeTrue()
        ->and($bookingPolicy->viewAny($cinemaAdmin))->toBeTrue()
        ->and($bookingPolicy->viewAny($unassignedAdmin))->toBeFalse()
        ->and($bookingPolicy->viewAny($validator))->toBeFalse()
        ->and($bookingPolicy->viewAny($customer))->toBeFalse()
        ->and($bookingPolicy->viewAnyOwn($customer))->toBeTrue()
        ->and($bookingPolicy->viewAnyOwn($unverifiedCustomer))->toBeTrue()
        ->and($bookingPolicy->viewAnyOwn($superAdmin))->toBeFalse()
        ->and($bookingPolicy->viewAnyOwn($cinemaAdmin))->toBeFalse()
        ->and($bookingPolicy->viewAnyOwn($validator))->toBeFalse()
        ->and($bookingPolicy->create($customer))->toBeTrue()
        ->and($bookingPolicy->create($unverifiedCustomer))->toBeFalse()
        ->and($bookingPolicy->create($superAdmin))->toBeFalse()
        ->and($bookingPolicy->view($customer, $bookingOwned))->toBeTrue()
        ->and($bookingPolicy->view($otherCustomer, $bookingOwned))->toBeFalse()
        ->and($bookingPolicy->view($cinemaAdmin, $bookingOwned))->toBeTrue()
        ->and($bookingPolicy->view($otherCinemaAdmin, $bookingOwned))->toBeFalse()
        ->and($bookingPolicy->view($superAdmin, $bookingOwned))->toBeTrue()
        ->and($bookingPolicy->view($validator, $bookingOwned))->toBeFalse()
        ->and($bookingPolicy->cancel($customer, $bookingOwned))->toBeTrue()
        ->and($bookingPolicy->cancel($otherCustomer, $bookingOwned))->toBeFalse()
        ->and($bookingPolicy->cancel($superAdmin, $bookingOwned))->toBeFalse();

    $paymentPolicy = new PaymentAttemptPolicy;
    expect($paymentPolicy->create($customer, $bookingOwned))->toBeTrue()
        ->and($paymentPolicy->create($unverifiedCustomer, $bookingOwned))->toBeFalse()
        ->and($paymentPolicy->create($otherCustomer, $bookingOwned))->toBeFalse()
        ->and($paymentPolicy->create($superAdmin, $bookingOwned))->toBeFalse()
        ->and($paymentPolicy->view($customer, $paymentOwned))->toBeTrue()
        ->and($paymentPolicy->view($otherCustomer, $paymentOwned))->toBeFalse()
        ->and($paymentPolicy->view($cinemaAdmin, $paymentOwned))->toBeTrue()
        ->and($paymentPolicy->view($otherCinemaAdmin, $paymentOwned))->toBeFalse()
        ->and($paymentPolicy->view($superAdmin, $paymentOwned))->toBeTrue();

    $ticketPolicy = new TicketPolicy;
    expect($ticketPolicy->view($customer, $ticketOwned))->toBeTrue()
        ->and($ticketPolicy->view($otherCustomer, $ticketOwned))->toBeFalse()
        ->and($ticketPolicy->view($cinemaAdmin, $ticketOwned))->toBeTrue()
        ->and($ticketPolicy->view($otherCinemaAdmin, $ticketOwned))->toBeFalse()
        ->and($ticketPolicy->view($superAdmin, $ticketOwned))->toBeTrue()
        ->and($ticketPolicy->view($validator, $ticketOwned))->toBeFalse()
        ->and($ticketPolicy->renderQr($customer, $ticketOwned))->toBeTrue()
        ->and($ticketPolicy->renderQr($otherCustomer, $ticketOwned))->toBeFalse()
        ->and($ticketPolicy->renderQr($superAdmin, $ticketOwned))->toBeFalse()
        ->and($ticketPolicy->renderQr($cinemaAdmin, $ticketOwned))->toBeFalse()
        ->and($ticketPolicy->validate($validator, $ticketOwned))->toBeTrue()
        ->and($ticketPolicy->validate($otherValidator, $ticketOwned))->toBeFalse()
        ->and($ticketPolicy->validate($unassignedValidator, $ticketOwned))->toBeFalse()
        ->and($ticketPolicy->validate($superAdmin, $ticketOwned))->toBeFalse()
        ->and($ticketPolicy->validate($cinemaAdmin, $ticketOwned))->toBeFalse()
        ->and($ticketPolicy->validate($customer, $ticketOwned))->toBeFalse()
        ->and($ticketPolicy->view($customer, $ticketViaBookingSeat))->toBeTrue()
        ->and($ticketPolicy->view($otherCustomer, $ticketViaBookingSeat))->toBeFalse()
        ->and($ticketPolicy->view($cinemaAdmin, $ticketViaBookingSeat))->toBeTrue()
        ->and($ticketPolicy->view($otherCinemaAdmin, $ticketViaBookingSeat))->toBeFalse()
        ->and($ticketPolicy->renderQr($customer, $ticketViaBookingSeat))->toBeTrue()
        ->and($ticketPolicy->renderQr($cinemaAdmin, $ticketViaBookingSeat))->toBeFalse()
        ->and($ticketPolicy->renderQr($superAdmin, $ticketViaBookingSeat))->toBeFalse()
        ->and($ticketPolicy->validate($validator, $ticketViaBookingSeat))->toBeTrue()
        ->and($ticketPolicy->validate($otherValidator, $ticketViaBookingSeat))->toBeFalse();

    $validationPolicy = new TicketValidationPolicy;
    expect($validationPolicy->viewAny($superAdmin))->toBeTrue()
        ->and($validationPolicy->viewAny($cinemaAdmin))->toBeTrue()
        ->and($validationPolicy->viewAny($validator))->toBeTrue()
        ->and($validationPolicy->viewAny($unassignedValidator))->toBeFalse()
        ->and($validationPolicy->viewAny($customer))->toBeFalse();

    $dataAuditOne = AuditLog::query()->make([
        'category' => AuditCategory::Data,
        'cinema_id' => 1,
    ]);
    $authAuditOne = AuditLog::query()->make([
        'category' => AuditCategory::Auth,
        'cinema_id' => 1,
    ]);

    expect(Gate::forUser($superAdmin)->allows('viewAny', [AuditLog::class, CinemaScope::all(), AuditCategory::Auth]))->toBeTrue()
        ->and(Gate::forUser($cinemaAdmin)->allows('viewAny', [AuditLog::class, CinemaScope::cinema(1), AuditCategory::Data]))->toBeTrue()
        ->and(Gate::forUser($cinemaAdmin)->allows('viewAny', [AuditLog::class, CinemaScope::cinema(1), AuditCategory::Auth]))->toBeFalse()
        ->and(Gate::forUser($cinemaAdmin)->allows('viewAny', [AuditLog::class, CinemaScope::cinema(2), AuditCategory::Data]))->toBeFalse()
        ->and(Gate::forUser($cinemaAdmin)->allows('view', $dataAuditOne))->toBeTrue()
        ->and(Gate::forUser($cinemaAdmin)->allows('view', $authAuditOne))->toBeFalse()
        ->and(Gate::forUser($otherCinemaAdmin)->allows('view', $dataAuditOne))->toBeFalse()
        ->and(Gate::forUser($validator)->allows('viewAny', AuditLog::class))->toBeFalse();

    expect(Gate::forUser($superAdmin)->allows('reports.view-sales', CinemaScope::all()))->toBeTrue()
        ->and(Gate::forUser($cinemaAdmin)->allows('reports.view-sales', CinemaScope::cinema(1)))->toBeTrue()
        ->and(Gate::forUser($cinemaAdmin)->allows('reports.view-sales', CinemaScope::cinema(2)))->toBeFalse()
        ->and(Gate::forUser($cinemaAdmin)->allows('reports.export-sales', CinemaScope::cinema(1)))->toBeTrue()
        ->and(Gate::forUser($validator)->allows('reports.export-sales'))->toBeFalse()
        ->and(Gate::forUser($customer)->allows('reports.view-sales'))->toBeFalse();

    expect(Gate::forUser($superAdmin)->allows('viewAny', User::class))->toBeTrue()
        ->and(Gate::forUser($cinemaAdmin)->allows('viewAny', User::class))->toBeFalse()
        ->and(Gate::forUser($superAdmin)->allows('create', User::class))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('update', $cinemaAdmin))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('update', $superAdmin))->toBeFalse()
        ->and(Gate::forUser($superAdmin)->allows('resetTwoFactor', $cinemaAdmin))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('resetTwoFactor', $customer))->toBeFalse();
})->group('T-AZ-18', 'T-AZ-07');

it('prevents locking or demoting self and the last active super admin in UserPolicy', function (): void {
    $onlySuperAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinemaAdmin = User::factory()->withRole(UserRole::CinemaAdmin)->withTwoFactor()->create();

    expect(Gate::forUser($onlySuperAdmin)->allows('lock', $onlySuperAdmin))->toBeFalse()
        ->and(Gate::forUser($onlySuperAdmin)->allows('changeRole', $onlySuperAdmin))->toBeFalse()
        ->and(Gate::forUser($onlySuperAdmin)->allows('lock', $cinemaAdmin))->toBeTrue()
        ->and(Gate::forUser($onlySuperAdmin)->allows('changeRole', $cinemaAdmin))->toBeTrue();

    $secondSuperAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();

    expect(Gate::forUser($onlySuperAdmin)->allows('lock', $secondSuperAdmin))->toBeTrue()
        ->and(Gate::forUser($onlySuperAdmin)->allows('changeRole', $secondSuperAdmin))->toBeTrue();

    $secondSuperAdmin->forceFill(['locked_at' => now()])->save();

    $thirdSuperAdmin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    expect(Gate::forUser($onlySuperAdmin)->allows('lock', $thirdSuperAdmin))->toBeTrue();

    $thirdSuperAdmin->forceFill(['locked_at' => now()])->save();

    // Now $onlySuperAdmin is again the sole unlocked SuperAdmin; a locked SuperAdmin cannot lock $onlySuperAdmin either
    expect(Gate::forUser($secondSuperAdmin)->allows('lock', $onlySuperAdmin))->toBeFalse()
        ->and(Gate::forUser($secondSuperAdmin)->allows('changeRole', $onlySuperAdmin))->toBeFalse();
})->group('T-AZ-10', 'T-AZ-18');
