<?php

declare(strict_types=1);

use App\Actions\Admin\CreateStudio;
use App\Actions\Admin\DeleteStudio;
use App\Actions\Admin\UpdateStudio;
use App\Actions\Admin\UpdateStudioLayout;
use App\Enums\AuditCategory;
use App\Enums\StudioType;
use App\Enums\UserRole;
use App\Exceptions\AdminRuleViolation;
use App\Exceptions\StaleModelException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Illuminate\Http\Request;

function studioActionActor(): User
{
    return User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
}

it('creates a studio and saves a valid seat layout with aisles and audit logs', function (): void {
    $actor = studioActionActor();
    $cinema = Cinema::factory()->create();
    $request = Request::create('/admin/studios', 'POST');

    $studio = app(CreateStudio::class)->handle($actor, $cinema, [
        'name' => 'Studio Baru 1',
        'type' => StudioType::Premier->value,
        'grid_rows' => 2,
        'grid_cols' => 4,
    ], $request);

    expect($studio->cinema_id)->toBe($cinema->id)
        ->and($studio->type)->toBe(StudioType::Premier)
        ->and($studio->ulid)->not->toBeEmpty();

    $seatsPayload = [
        ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => true],
        ['row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 3, 'is_enabled' => false],
        ['row_label' => 'B', 'number' => 1, 'grid_row' => 2, 'grid_col' => 1],
    ];

    app(UpdateStudioLayout::class)->handle($actor, $studio, [
        'seats' => $seatsPayload,
        'updated_at' => $studio->updated_at?->toIso8601String() ?? '',
    ], $request);

    $savedSeats = Seat::query()
        ->where('studio_id', $studio->id)
        ->orderBy('grid_row')
        ->orderBy('grid_col')
        ->get();

    expect($savedSeats)->toHaveCount(3)
        ->and($savedSeats[0]->row_label.$savedSeats[0]->number)->toBe('A1')
        ->and($savedSeats[0]->is_enabled)->toBeTrue()
        ->and($savedSeats[1]->row_label.$savedSeats[1]->number)->toBe('A2')
        ->and($savedSeats[1]->grid_col)->toBe(3)
        ->and($savedSeats[1]->is_enabled)->toBeFalse()
        ->and($savedSeats[2]->row_label.$savedSeats[2]->number)->toBe('B1')
        ->and($savedSeats[2]->is_enabled)->toBeTrue();

    expect(AuditLog::query()->where('category', AuditCategory::Data->value)->where('event', 'data.studio_created')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('category', AuditCategory::Data->value)->where('event', 'data.seat_layout_updated')->exists())->toBeTrue();
})->group('T-AD-07');

it('swaps existing seat positions without unique constraint collisions', function (): void {
    $actor = studioActionActor();
    $studio = Studio::factory()->create(['grid_rows' => 2, 'grid_cols' => 2]);
    $seatA1 = Seat::query()->create(['studio_id' => $studio->id, 'row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1]);
    $seatA2 = Seat::query()->create(['studio_id' => $studio->id, 'row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 2]);

    app(UpdateStudioLayout::class)->handle($actor, $studio, [
        'seats' => [
            ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 2, 'is_enabled' => true],
            ['row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => false],
        ],
        'updated_at' => $studio->updated_at?->toIso8601String() ?? '',
    ], Request::create('/admin/studios/'.$studio->ulid.'/layout', 'PUT'));

    $seatA1->refresh();
    $seatA2->refresh();

    expect($seatA1->grid_col)->toBe(2)
        ->and($seatA1->is_enabled)->toBeTrue()
        ->and($seatA2->grid_col)->toBe(1)
        ->and($seatA2->is_enabled)->toBeFalse();
})->group('T-AD-07');

it('rejects structural layout changes when studio has upcoming showtimes and rolls back all changes', function (): void {
    $actor = studioActionActor();
    $studio = Studio::factory()->create(['grid_rows' => 2, 'grid_cols' => 3]);
    $seatA1 = Seat::query()->create(['studio_id' => $studio->id, 'row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1]);
    Seat::query()->create(['studio_id' => $studio->id, 'row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 2]);

    Showtime::factory()->for($studio)->create([
        'cinema_id' => $studio->cinema_id,
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHours(2),
    ]);

    expect(fn () => app(UpdateStudioLayout::class)->handle($actor, $studio, [
        'seats' => [
            ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => false],
            ['row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 2, 'is_enabled' => true],
            ['row_label' => 'A', 'number' => 3, 'grid_row' => 1, 'grid_col' => 3, 'is_enabled' => true],
        ],
        'updated_at' => $studio->updated_at?->toIso8601String() ?? '',
    ], Request::create('/admin/studios/'.$studio->ulid.'/layout', 'PUT')))
        ->toThrow(AdminRuleViolation::class);

    // Rolled back completely, including the valid toggle on A1
    expect($seatA1->fresh()?->is_enabled)->toBeTrue()
        ->and(Seat::query()->where('studio_id', $studio->id)->count())->toBe(2);
})->group('T-AD-08');

it('allows structural changes with only past or soft-deleted showtimes except deleting seats referenced by bookings', function (): void {
    $actor = studioActionActor();
    $studio = Studio::factory()->create(['grid_rows' => 2, 'grid_cols' => 3]);
    $seatA1 = Seat::query()->create(['studio_id' => $studio->id, 'row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1]);
    $seatA2 = Seat::query()->create(['studio_id' => $studio->id, 'row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 2]);

    $pastShowtime = Showtime::factory()->for($studio)->create([
        'cinema_id' => $studio->cinema_id,
        'starts_at' => now()->subDays(2),
        'ends_at' => now()->subDays(2)->addHours(2),
    ]);

    $booking = Booking::factory()->for($pastShowtime)->paid()->create();
    BookingSeat::query()->create([
        'booking_id' => $booking->id,
        'showtime_id' => $pastShowtime->id,
        'studio_id' => $studio->id,
        'seat_id' => $seatA1->id,
        'expires_at' => null,
    ]);

    // Removing A1 fails because it is referenced in booking_seats
    expect(fn () => app(UpdateStudioLayout::class)->handle($actor, $studio, [
        'seats' => [
            ['row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 2, 'is_enabled' => true],
        ],
        'updated_at' => $studio->updated_at?->toIso8601String() ?? '',
    ], Request::create('/admin/studios/'.$studio->ulid.'/layout', 'PUT')))
        ->toThrow(AdminRuleViolation::class);

    // Removing unreferenced A2 and adding A3 succeeds
    app(UpdateStudioLayout::class)->handle($actor, $studio, [
        'seats' => [
            ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => true],
            ['row_label' => 'A', 'number' => 3, 'grid_row' => 1, 'grid_col' => 3, 'is_enabled' => true],
        ],
        'updated_at' => $studio->updated_at?->toIso8601String() ?? '',
    ], Request::create('/admin/studios/'.$studio->ulid.'/layout', 'PUT'));

    expect(Seat::query()->whereKey($seatA2->id)->exists())->toBeFalse()
        ->and(Seat::query()->where('studio_id', $studio->id)->where('row_label', 'A')->where('number', 3)->exists())->toBeTrue();
})->group('T-AD-08');

it('rejects disabling seats with active pending or paid upcoming claims and allows expired or released claims', function (): void {
    $actor = studioActionActor();
    $studio = Studio::factory()->create(['grid_rows' => 2, 'grid_cols' => 4]);
    $seatPending = Seat::query()->create(['studio_id' => $studio->id, 'row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1]);
    $seatPaid = Seat::query()->create(['studio_id' => $studio->id, 'row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 2]);
    $seatExpired = Seat::query()->create(['studio_id' => $studio->id, 'row_label' => 'A', 'number' => 3, 'grid_row' => 1, 'grid_col' => 3]);
    $seatReleased = Seat::query()->create(['studio_id' => $studio->id, 'row_label' => 'A', 'number' => 4, 'grid_row' => 1, 'grid_col' => 4]);

    $showtime = Showtime::factory()->for($studio)->create([
        'cinema_id' => $studio->cinema_id,
        'starts_at' => now()->addHours(2),
        'ends_at' => now()->addHours(4),
    ]);

    $pendingBooking = Booking::factory()->for($showtime)->create();
    BookingSeat::query()->create([
        'booking_id' => $pendingBooking->id,
        'showtime_id' => $showtime->id,
        'studio_id' => $studio->id,
        'seat_id' => $seatPending->id,
        'expires_at' => now()->addMinutes(8),
    ]);

    $paidBooking = Booking::factory()->for($showtime)->paid()->create();
    BookingSeat::query()->create([
        'booking_id' => $paidBooking->id,
        'showtime_id' => $showtime->id,
        'studio_id' => $studio->id,
        'seat_id' => $seatPaid->id,
        'expires_at' => null,
    ]);

    $expiredBooking = Booking::factory()->for($showtime)->create();
    BookingSeat::query()->create([
        'booking_id' => $expiredBooking->id,
        'showtime_id' => $showtime->id,
        'studio_id' => $studio->id,
        'seat_id' => $seatExpired->id,
        'expires_at' => now()->subMinute(),
    ]);

    $cancelledBooking = Booking::factory()->for($showtime)->cancelled()->create();
    $releasedClaim = new BookingSeat([
        'booking_id' => $cancelledBooking->id,
        'showtime_id' => $showtime->id,
        'studio_id' => $studio->id,
        'seat_id' => $seatReleased->id,
        'expires_at' => null,
    ]);
    $releasedClaim->forceFill(['is_active' => null, 'released_at' => now()->subMinutes(5)])->save();

    // Disabling pending claim seat fails and rolls back
    expect(fn () => app(UpdateStudioLayout::class)->handle($actor, $studio, [
        'seats' => [
            ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => false],
            ['row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 2, 'is_enabled' => true],
            ['row_label' => 'A', 'number' => 3, 'grid_row' => 1, 'grid_col' => 3, 'is_enabled' => false],
            ['row_label' => 'A', 'number' => 4, 'grid_row' => 1, 'grid_col' => 4, 'is_enabled' => true],
        ],
        'updated_at' => $studio->updated_at?->toIso8601String() ?? '',
    ], Request::create('/admin/studios/'.$studio->ulid.'/layout', 'PUT')))
        ->toThrow(AdminRuleViolation::class);

    expect($seatPending->fresh()?->is_enabled)->toBeTrue()
        ->and($seatExpired->fresh()?->is_enabled)->toBeTrue();

    // Disabling paid upcoming claim seat fails
    expect(fn () => app(UpdateStudioLayout::class)->handle($actor, $studio, [
        'seats' => [
            ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => true],
            ['row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 2, 'is_enabled' => false],
            ['row_label' => 'A', 'number' => 3, 'grid_row' => 1, 'grid_col' => 3, 'is_enabled' => true],
            ['row_label' => 'A', 'number' => 4, 'grid_row' => 1, 'grid_col' => 4, 'is_enabled' => true],
        ],
        'updated_at' => $studio->updated_at?->toIso8601String() ?? '',
    ], Request::create('/admin/studios/'.$studio->ulid.'/layout', 'PUT')))
        ->toThrow(AdminRuleViolation::class);

    // Disabling expired and released claim seats succeeds even with upcoming showtime
    app(UpdateStudioLayout::class)->handle($actor, $studio, [
        'seats' => [
            ['row_label' => 'A', 'number' => 1, 'grid_row' => 1, 'grid_col' => 1, 'is_enabled' => true],
            ['row_label' => 'A', 'number' => 2, 'grid_row' => 1, 'grid_col' => 2, 'is_enabled' => true],
            ['row_label' => 'A', 'number' => 3, 'grid_row' => 1, 'grid_col' => 3, 'is_enabled' => false],
            ['row_label' => 'A', 'number' => 4, 'grid_row' => 1, 'grid_col' => 4, 'is_enabled' => false],
        ],
        'updated_at' => $studio->updated_at?->toIso8601String() ?? '',
    ], Request::create('/admin/studios/'.$studio->ulid.'/layout', 'PUT'));

    expect($seatExpired->fresh()?->is_enabled)->toBeFalse()
        ->and($seatReleased->fresh()?->is_enabled)->toBeFalse();
})->group('T-AD-09', 'T-ST-21');

it('enforces type lock, grid bounds, optimistic lock, and delete restriction on studios', function (): void {
    $actor = studioActionActor();
    $studio = Studio::factory()->create(['type' => StudioType::Regular->value, 'grid_rows' => 5, 'grid_cols' => 5]);
    Seat::query()->create(['studio_id' => $studio->id, 'row_label' => 'D', 'number' => 1, 'grid_row' => 4, 'grid_col' => 4]);

    // Grid shrink below existing seats is blocked
    expect(fn () => app(UpdateStudio::class)->handle($actor, $studio, [
        'name' => $studio->name,
        'type' => StudioType::Regular->value,
        'grid_rows' => 3,
        'grid_cols' => 5,
        'updated_at' => $studio->updated_at?->toIso8601String() ?? '',
    ], Request::create('/admin/studios/'.$studio->ulid, 'PUT')))
        ->toThrow(AdminRuleViolation::class);

    // Stale updated_at throws StaleModelException
    expect(fn () => app(UpdateStudio::class)->handle($actor, $studio, [
        'name' => 'Studio Baru',
        'type' => StudioType::Regular->value,
        'grid_rows' => 5,
        'grid_cols' => 5,
        'updated_at' => $studio->updated_at?->subMinute()->toIso8601String() ?? '',
    ], Request::create('/admin/studios/'.$studio->ulid, 'PUT')))
        ->toThrow(StaleModelException::class);

    // Soft-deleted showtime still locks type change and deletion
    $showtime = Showtime::factory()->for($studio)->create(['cinema_id' => $studio->cinema_id]);
    $showtime->delete();

    expect(fn () => app(UpdateStudio::class)->handle($actor, $studio, [
        'name' => $studio->name,
        'type' => StudioType::Premier->value,
        'grid_rows' => 5,
        'grid_cols' => 5,
        'updated_at' => $studio->updated_at?->toIso8601String() ?? '',
    ], Request::create('/admin/studios/'.$studio->ulid, 'PUT')))
        ->toThrow(AdminRuleViolation::class);

    expect(fn () => app(DeleteStudio::class)->handle($actor, $studio, Request::create('/admin/studios/'.$studio->ulid, 'DELETE')))
        ->toThrow(AdminRuleViolation::class);

    // Studio with zero showtimes can be deleted cleanly
    $emptyStudio = Studio::factory()->create(['cinema_id' => $studio->cinema_id]);
    app(DeleteStudio::class)->handle($actor, $emptyStudio, Request::create('/admin/studios/'.$emptyStudio->ulid, 'DELETE'));

    expect(Studio::query()->whereKey($emptyStudio->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event', 'data.studio_deleted')->where('subject_id', $emptyStudio->id)->exists())->toBeTrue();
})->group('T-AD-07', 'T-AD-28');
