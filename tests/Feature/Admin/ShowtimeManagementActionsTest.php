<?php

declare(strict_types=1);

use App\Actions\Admin\CreateShowtime;
use App\Actions\Admin\DeleteShowtime;
use App\Actions\Admin\UpdateShowtime;
use App\Enums\AuditCategory;
use App\Enums\DayType;
use App\Enums\StudioType;
use App\Enums\UserRole;
use App\Exceptions\AdminRuleViolation;
use App\Exceptions\ShowtimeOverlapException;
use App\Exceptions\StaleModelException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\PricingRule;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Support\CatalogCache;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

function seedCinemaPricing(Cinema $cinema, int $weekdayPrice = 45000, int $weekendPrice = 60000): void
{
    PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekday,
        'price' => $weekdayPrice,
    ]);
    PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekend,
        'price' => $weekendPrice,
    ]);
}

it('creates a valid showtime with derived ends_at, snapshot price, audit log, and cache invalidation', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));

    $admin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->create([
        'duration_minutes' => 115,
        'release_date' => '2026-12-01',
    ]);
    seedCinemaPricing($cinema, 45000, 60000);

    $cache = app(CatalogCache::class);
    $cache->remember(['home', "cinema:{$cinema->id}", "film:{$film->id}"], 'b7-create-test', 120, static fn (): string => 'stale');

    $request = Request::create('/admin/showtimes', 'POST');

    // Monday 2026-12-14 14:00 WIB -> 07:00 UTC (weekday)
    $defaultStartUtc = CarbonImmutable::parse('2026-12-14 07:00:00', 'UTC');
    $created = app(CreateShowtime::class)->handle($studio, $film, $defaultStartUtc, null, $admin, $request);

    expect($created->cinema_id)->toBe($cinema->id)
        ->and($created->studio_id)->toBe($studio->id)
        ->and($created->film_id)->toBe($film->id)
        ->and($created->ends_at->toIso8601String())->toBe($defaultStartUtc->addMinutes(115)->toIso8601String())
        ->and($created->price_per_seat)->toBe(45000);

    $audit = AuditLog::query()
        ->where('event', 'data.showtime_created')
        ->where('subject_id', $created->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Data)
        ->and($audit?->actor_user_id)->toBe($admin->id)
        ->and($audit?->cinema_id)->toBe($cinema->id)
        ->and($audit?->metadata)->toHaveKey('after')
        ->and($audit?->metadata['after']['price_per_seat'])->toBe(45000);

    $cacheValue = $cache->remember(['home', "cinema:{$cinema->id}", "film:{$film->id}"], 'b7-create-test', 120, static fn (): string => 'fresh');
    expect($cacheValue)->toBe('fresh');

    // Saturday 2026-12-19 19:00 WIB -> custom price override
    $customStartUtc = CarbonImmutable::parse('2026-12-19 12:00:00', 'UTC');
    $custom = app(CreateShowtime::class)->handle($studio, $film, $customStartUtc, 75000, $admin, $request);
    expect($custom->price_per_seat)->toBe(75000);
})->group('T-AD-11');

it('rejects overlapping showtimes including the 15-minute cleaning gap and names the conflict', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));

    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->create([
        'duration_minutes' => 120,
        'release_date' => '2026-12-01',
    ]);
    seedCinemaPricing($cinema);

    // 14:00 - 16:00 WIB
    $existing = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-15 07:00:00', 'UTC'),
        'ends_at' => CarbonImmutable::parse('2026-12-15 09:00:00', 'UTC'),
    ]);

    // Soft-deleted showtime at 10:00 - 12:00 WIB must not block
    Showtime::factory()->for($cinema)->for($studio)->for($film)->trashed()->create([
        'starts_at' => CarbonImmutable::parse('2026-12-15 03:00:00', 'UTC'),
        'ends_at' => CarbonImmutable::parse('2026-12-15 05:00:00', 'UTC'),
    ]);

    $action = app(CreateShowtime::class);

    // 16:14 WIB overlaps after-gap (15 min)
    $caught = null;
    try {
        $action->handle($studio, $film, CarbonImmutable::parse('2026-12-15 09:14:00', 'UTC'), 45000);
    } catch (ShowtimeOverlapException $e) {
        $caught = $e;
    }

    expect($caught)->toBeInstanceOf(ShowtimeOverlapException::class)
        ->and($caught?->getMessage())->toContain($existing->ulid)
        ->and($caught?->getMessage())->toContain('14:00-16:00 WIB');

    // 11:46 - 13:46 WIB overlaps before-gap (15 min)
    expect(fn () => $action->handle($studio, $film, CarbonImmutable::parse('2026-12-15 04:46:00', 'UTC'), 45000))
        ->toThrow(ShowtimeOverlapException::class);

    // Exact 15-minute gap (16:15 WIB) succeeds
    $afterBoundary = $action->handle($studio, $film, CarbonImmutable::parse('2026-12-15 09:15:00', 'UTC'), 45000);
    expect($afterBoundary->id)->toBeGreaterThan($existing->id);

    // Overlapping only with soft-deleted showtime succeeds
    $reusedSlot = $action->handle($studio, $film, CarbonImmutable::parse('2026-12-15 03:00:00', 'UTC'), 45000);
    expect($reusedSlot->id)->toBeGreaterThan($afterBoundary->id);
})->group('T-AD-12');

it('blocks changing film, studio, or starts_at when showtime has pending or paid bookings but allows when only expired or cancelled', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));

    $admin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinema = Cinema::factory()->create();
    $studioA = Studio::factory()->for($cinema)->regular()->create();
    $studioB = Studio::factory()->for($cinema)->regular()->create();
    $filmA = Film::factory()->create(['duration_minutes' => 100, 'release_date' => '2026-12-01']);
    $filmB = Film::factory()->create(['duration_minutes' => 110, 'release_date' => '2026-12-01']);
    $request = Request::create('/admin/showtimes', 'PUT');
    $updater = app(UpdateShowtime::class);

    $pendingShowtime = Showtime::factory()->for($cinema)->for($studioA)->for($filmA)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-15 07:00:00', 'UTC'),
        'ends_at' => CarbonImmutable::parse('2026-12-15 08:40:00', 'UTC'),
        'price_per_seat' => 45000,
    ]);
    Booking::factory()->for($pendingShowtime)->pendingPayment()->create();

    $tokenPending = (string) $pendingShowtime->updated_at?->toIso8601String();
    expect(fn () => $updater->handle($admin, $pendingShowtime, $studioA, $filmA, CarbonImmutable::parse('2026-12-15 09:00:00', 'UTC'), 45000, $tokenPending, $request))
        ->toThrow(AdminRuleViolation::class);
    expect(fn () => $updater->handle($admin, $pendingShowtime, $studioB, $filmA, $pendingShowtime->starts_at, 45000, $tokenPending, $request))
        ->toThrow(AdminRuleViolation::class);
    expect(fn () => $updater->handle($admin, $pendingShowtime, $studioA, $filmB, $pendingShowtime->starts_at, 45000, $tokenPending, $request))
        ->toThrow(AdminRuleViolation::class);

    $paidShowtime = Showtime::factory()->for($cinema)->for($studioA)->for($filmA)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-16 07:00:00', 'UTC'),
        'ends_at' => CarbonImmutable::parse('2026-12-16 08:40:00', 'UTC'),
        'price_per_seat' => 45000,
    ]);
    Booking::factory()->for($paidShowtime)->paid()->create();

    $tokenPaid = (string) $paidShowtime->updated_at?->toIso8601String();
    expect(fn () => $updater->handle($admin, $paidShowtime, $studioA, $filmA, CarbonImmutable::parse('2026-12-16 10:00:00', 'UTC'), 45000, $tokenPaid, $request))
        ->toThrow(AdminRuleViolation::class);

    $inactiveShowtime = Showtime::factory()->for($cinema)->for($studioA)->for($filmA)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-17 07:00:00', 'UTC'),
        'ends_at' => CarbonImmutable::parse('2026-12-17 08:40:00', 'UTC'),
        'price_per_seat' => 45000,
    ]);
    Booking::factory()->for($inactiveShowtime)->expired()->create();
    Booking::factory()->for($inactiveShowtime)->cancelled()->create();

    $newStart = CarbonImmutable::parse('2026-12-17 10:00:00', 'UTC');
    $updated = $updater->handle(
        $admin,
        $inactiveShowtime,
        $studioB,
        $filmB,
        $newStart,
        50000,
        (string) $inactiveShowtime->updated_at?->toIso8601String(),
        $request,
    );

    expect($updated->studio_id)->toBe($studioB->id)
        ->and($updated->film_id)->toBe($filmB->id)
        ->and($updated->starts_at->toIso8601String())->toBe($newStart->toIso8601String())
        ->and($updated->ends_at->toIso8601String())->toBe($newStart->addMinutes(110)->toIso8601String());
})->group('T-AD-14');

it('allows updating price on a showtime with active bookings without changing booking snapshots or ends_at', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));

    $admin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->create(['duration_minutes' => 100, 'release_date' => '2026-12-01']);

    $originalEndsAt = CarbonImmutable::parse('2026-12-15 08:40:00', 'UTC');
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-15 07:00:00', 'UTC'),
        'ends_at' => $originalEndsAt,
        'price_per_seat' => 45000,
    ]);

    // Simulate film duration edit after showtime creation; price-only edit must keep existing ends_at.
    $film->update(['duration_minutes' => 150]);

    $pendingBooking = Booking::factory()->for($showtime)->pendingPayment()->create([
        'seat_count' => 2,
        'unit_price' => 45000,
        'total_amount' => 90000,
    ]);
    $paidBooking = Booking::factory()->for($showtime)->paid()->create([
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
    ]);

    $request = Request::create('/admin/showtimes/'.$showtime->ulid, 'PUT');
    $updated = app(UpdateShowtime::class)->handle(
        $admin,
        $showtime,
        $studio,
        $film->fresh() ?? $film,
        $showtime->starts_at,
        65000,
        (string) $showtime->updated_at?->toIso8601String(),
        $request,
    );

    expect($updated->price_per_seat)->toBe(65000)
        ->and($updated->ends_at->toIso8601String())->toBe($originalEndsAt->toIso8601String())
        ->and($pendingBooking->fresh()?->unit_price)->toBe(45000)
        ->and($pendingBooking->fresh()?->total_amount)->toBe(90000)
        ->and($paidBooking->fresh()?->unit_price)->toBe(45000)
        ->and($paidBooking->fresh()?->total_amount)->toBe(45000);

    $audit = AuditLog::query()
        ->where('event', 'data.showtime_updated')
        ->where('subject_id', $showtime->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->metadata['before']['price_per_seat'])->toBe(45000)
        ->and($audit?->metadata['after']['price_per_seat'])->toBe(65000);
})->group('T-AD-15');

it('blocks deleting showtime with active bookings and soft-deletes when none are active', function (): void {
    $admin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $request = Request::create('/admin/showtimes', 'DELETE');
    $deleter = app(DeleteShowtime::class);

    $withPending = Showtime::factory()->create();
    Booking::factory()->for($withPending)->pendingPayment()->create();
    expect(fn () => $deleter->handle($admin, $withPending, $request))
        ->toThrow(AdminRuleViolation::class);
    expect($withPending->fresh())->not->toBeNull();

    $withPaid = Showtime::factory()->create();
    Booking::factory()->for($withPaid)->paid()->create();
    expect(fn () => $deleter->handle($admin, $withPaid, $request))
        ->toThrow(AdminRuleViolation::class);
    expect($withPaid->fresh())->not->toBeNull();

    $deletable = Showtime::factory()->create();
    Booking::factory()->for($deletable)->expired()->create();
    Booking::factory()->for($deletable)->cancelled()->create();

    $deleter->handle($admin, $deletable, $request);

    expect(Showtime::query()->find($deletable->id))->toBeNull()
        ->and(Showtime::withTrashed()->find($deletable->id)?->trashed())->toBeTrue();

    $audit = AuditLog::query()
        ->where('event', 'data.showtime_deleted')
        ->where('subject_id', $deletable->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->category)->toBe(AuditCategory::Data)
        ->and($audit?->metadata)->toHaveKey('before');
})->group('T-AD-16');

it('throws StaleModelException when updating a showtime with a stale updated_at timestamp', function (): void {
    $admin = User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
    $studio = Studio::factory()->regular()->create();
    $film = Film::factory()->create(['duration_minutes' => 100, 'release_date' => '2026-12-01']);
    $showtime = Showtime::factory()->for($studio)->for($film)->create([
        'cinema_id' => $studio->cinema_id,
        'starts_at' => CarbonImmutable::parse('2026-12-20 07:00:00', 'UTC'),
        'ends_at' => CarbonImmutable::parse('2026-12-20 08:40:00', 'UTC'),
        'price_per_seat' => 45000,
    ]);

    $staleToken = (string) $showtime->updated_at?->subMinute()->toIso8601String();
    $request = Request::create('/admin/showtimes/'.$showtime->ulid, 'PUT');

    expect(fn () => app(UpdateShowtime::class)->handle(
        $admin,
        $showtime,
        $studio,
        $film,
        $showtime->starts_at,
        55000,
        $staleToken,
        $request,
    ))->toThrow(StaleModelException::class);

    expect($showtime->fresh()?->price_per_seat)->toBe(45000);
})->group('T-AD-28');
