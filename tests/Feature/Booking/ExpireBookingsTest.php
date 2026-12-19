<?php

declare(strict_types=1);

use App\Actions\Booking\ExpireBookings;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\PaymentAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::forget(ExpireBookings::HEARTBEAT_CACHE_KEY);
});

it('expires overdue pending bookings, releases seats, and expires active payment attempts', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    $overdueBooking = Booking::factory()->pendingPayment()->withSeats(['A1', 'A2'])->create([
        'expires_at' => $nowUtc->subMinute(),
    ]);
    BookingSeat::query()
        ->where('booking_id', $overdueBooking->id)
        ->update(['expires_at' => $nowUtc->subMinute()]);

    $overdueAttempt = PaymentAttempt::factory()->for($overdueBooking)->initiated()->create([
        'expires_at' => $nowUtc->addMinutes(5),
    ]);

    $activeBooking = Booking::factory()->pendingPayment()->withSeats(['B1'])->create([
        'expires_at' => $nowUtc->addMinutes(8),
    ]);
    $expiredStandaloneAttempt = PaymentAttempt::factory()->for($activeBooking)->initiated()->create([
        'expires_at' => $nowUtc->subSeconds(10),
    ]);

    $this->artisan('richie:expire-bookings')
        ->assertExitCode(0);

    $overdueBooking->refresh();
    $overdueClaims = BookingSeat::query()->where('booking_id', $overdueBooking->id)->get();
    $overdueAttempt->refresh();

    $activeBooking->refresh();
    $activeClaim = BookingSeat::query()->where('booking_id', $activeBooking->id)->firstOrFail();
    $expiredStandaloneAttempt->refresh();

    expect($overdueBooking->status)->toBe(BookingStatus::Expired)
        ->and($overdueBooking->is_pending)->toBeNull()
        ->and($overdueBooking->expired_at)->not->toBeNull()
        ->and($overdueClaims)->toHaveCount(2)
        ->and($overdueClaims->every(fn (BookingSeat $claim): bool => $claim->is_active === null && $claim->released_at !== null))->toBeTrue()
        ->and($overdueAttempt->status)->toBe(PaymentStatus::Expired)
        ->and($overdueAttempt->is_active)->toBeNull()
        ->and($overdueAttempt->completed_at)->not->toBeNull()
        ->and($overdueAttempt->failure_reason)->toBe('booking_expired')
        ->and($activeBooking->status)->toBe(BookingStatus::PendingPayment)
        ->and($activeBooking->is_pending)->toBe(1)
        ->and($activeClaim->is_active)->toBe(1)
        ->and($expiredStandaloneAttempt->status)->toBe(PaymentStatus::Expired)
        ->and($expiredStandaloneAttempt->is_active)->toBeNull()
        ->and($expiredStandaloneAttempt->completed_at)->not->toBeNull()
        ->and($expiredStandaloneAttempt->failure_reason)->toBe('attempt_expired')
        ->and(Cache::get(ExpireBookings::HEARTBEAT_CACHE_KEY))->toBe($nowUtc->toIso8601String());

    expect(Artisan::call('richie:check-integrity'))->toBe(0);
})->group('T-ST-16');

it('schedules richie:expire-bookings every minute without overlapping on one server', function (): void {
    $schedule = app(Schedule::class);
    $matchingEvents = array_values(array_filter(
        $schedule->events(),
        static fn (Event $event): bool => str_contains((string) $event->command, 'richie:expire-bookings'),
    ));

    expect($matchingEvents)->toHaveCount(1);

    $event = $matchingEvents[0];
    expect($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
})->group('T-ST-16');

it('leaves paid bookings and non-expired pending bookings untouched when expiring', function (): void {
    $nowUtc = CarbonImmutable::parse('2026-12-20 06:00:00', 'UTC');
    $this->travelTo($nowUtc);

    $paidBooking = Booking::factory()->paid($nowUtc->subMinutes(2))->withSeats(['A1'])->create([
        'expires_at' => $nowUtc->subMinutes(5),
    ]);
    $paidClaim = BookingSeat::query()->where('booking_id', $paidBooking->id)->firstOrFail();

    $pendingBooking = Booking::factory()->pendingPayment()->withSeats(['A2'])->create([
        'expires_at' => $nowUtc->addMinutes(5),
    ]);
    $pendingClaim = BookingSeat::query()->where('booking_id', $pendingBooking->id)->firstOrFail();

    $action = app(ExpireBookings::class);
    $summary = $action->handle($nowUtc);

    expect($summary)->toBe([
        'expired_bookings' => 0,
        'expired_attempts' => 0,
        'failed' => 0,
    ]);

    expect($action->expireBooking($paidBooking->id, $nowUtc))->toBeFalse()
        ->and($action->expireBooking($pendingBooking->id, $nowUtc))->toBeFalse();

    $paidBooking->refresh();
    $paidClaim->refresh();
    $pendingBooking->refresh();
    $pendingClaim->refresh();

    expect($paidBooking->status)->toBe(BookingStatus::Paid)
        ->and($paidBooking->is_pending)->toBeNull()
        ->and($paidBooking->expired_at)->toBeNull()
        ->and($paidClaim->is_active)->toBe(1)
        ->and($paidClaim->released_at)->toBeNull()
        ->and($pendingBooking->status)->toBe(BookingStatus::PendingPayment)
        ->and($pendingBooking->is_pending)->toBe(1)
        ->and($pendingClaim->is_active)->toBe(1)
        ->and($pendingClaim->released_at)->toBeNull();
})->group('T-ST-17');
