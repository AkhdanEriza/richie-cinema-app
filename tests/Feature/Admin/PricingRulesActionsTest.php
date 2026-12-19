<?php

declare(strict_types=1);

use App\Actions\Admin\CreateShowtime;
use App\Actions\Admin\UpdatePricingRules;
use App\Enums\AuditCategory;
use App\Enums\DayType;
use App\Enums\StudioType;
use App\Enums\UserRole;
use App\Exceptions\StaleModelException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\PricingRule;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

function pricingActionActor(): User
{
    return User::factory()->withRole(UserRole::SuperAdmin)->withTwoFactor()->create();
}

it('keeps existing showtime prices unchanged when pricing rules are updated while new showtimes use new prices', function (): void {
    $actor = pricingActionActor();
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->create(['release_date' => '2026-12-01']);

    $rule = PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekday,
        'price' => 45000,
    ]);
    $weekendRule = PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekend,
        'price' => 60000,
    ]);

    // Wednesday 2026-12-16 14:00 WIB -> 07:00 UTC (weekday)
    $weekdayStartUtc = CarbonImmutable::create(2026, 12, 16, 7, 0, 0, 'UTC');
    $existingShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $weekdayStartUtc,
        'ends_at' => $weekdayStartUtc->addMinutes($film->duration_minutes),
        'price_per_seat' => 45000,
    ]);

    $maxUpdatedAt = $weekendRule->updated_at !== null && $rule->updated_at !== null && $weekendRule->updated_at->greaterThan($rule->updated_at)
        ? $weekendRule->updated_at
        : $rule->updated_at;

    app(UpdatePricingRules::class)->handle($actor, $cinema, [
        'rules' => [
            ['studio_type' => 'regular', 'day_type' => 'weekday', 'price' => 52000],
            ['studio_type' => 'regular', 'day_type' => 'weekend', 'price' => 70000],
        ],
        'updated_at' => $maxUpdatedAt?->toIso8601String(),
    ], Request::create('/admin/pricing-rules', 'PUT'));

    expect($existingShowtime->fresh()?->price_per_seat)->toBe(45000);

    // Thursday 2026-12-17 14:00 WIB (weekday)
    $newWeekdayShowtime = app(CreateShowtime::class)->handle(
        $studio,
        $film,
        CarbonImmutable::create(2026, 12, 17, 7, 0, 0, 'UTC'),
    );
    // Saturday 2026-12-19 14:00 WIB (weekend)
    $newWeekendShowtime = app(CreateShowtime::class)->handle(
        $studio,
        $film,
        CarbonImmutable::create(2026, 12, 19, 7, 0, 0, 'UTC'),
    );

    expect($newWeekdayShowtime->price_per_seat)->toBe(52000)
        ->and($newWeekendShowtime->price_per_seat)->toBe(70000);

    $audit = AuditLog::query()
        ->where('category', AuditCategory::Data->value)
        ->where('event', 'data.pricing_rule_updated')
        ->where('cinema_id', $cinema->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->metadata['before'])->toEqual([
            'regular.weekday' => 45000,
            'regular.weekend' => 60000,
        ])
        ->and($audit?->metadata['after'])->toEqual([
            'regular.weekday' => 52000,
            'regular.weekend' => 70000,
        ]);
})->group('T-AD-10');

it('applies updated pricing only to upcoming unbooked showtimes when requested', function (): void {
    $this->travelTo(CarbonImmutable::create(2026, 12, 15, 3, 0, 0, 'UTC')); // Tuesday 10:00 WIB

    $actor = pricingActionActor();
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->regular()->create();
    $film = Film::factory()->create(['release_date' => '2026-12-01']);

    $rule = PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekday,
        'price' => 40000,
    ]);

    $pastShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 14, 7, 0, 0, 'UTC'),
        'ends_at' => CarbonImmutable::create(2026, 12, 14, 9, 0, 0, 'UTC'),
        'price_per_seat' => 40000,
    ]);

    $upcomingUnbooked = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 16, 7, 0, 0, 'UTC'),
        'ends_at' => CarbonImmutable::create(2026, 12, 16, 9, 0, 0, 'UTC'),
        'price_per_seat' => 40000,
    ]);

    $upcomingBooked = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 17, 7, 0, 0, 'UTC'),
        'ends_at' => CarbonImmutable::create(2026, 12, 17, 9, 0, 0, 'UTC'),
        'price_per_seat' => 40000,
    ]);
    Booking::factory()->for($upcomingBooked)->create(['cinema_id' => $cinema->id]);

    $result = app(UpdatePricingRules::class)->handle($actor, $cinema, [
        'rules' => [
            ['studio_type' => 'regular', 'day_type' => 'weekday', 'price' => 55000],
        ],
        'apply_to_upcoming_showtimes' => true,
        'updated_at' => $rule->updated_at?->toIso8601String(),
    ], Request::create('/admin/pricing-rules', 'PUT'));

    expect($result['updated_showtimes_count'])->toBe(1)
        ->and($pastShowtime->fresh()?->price_per_seat)->toBe(40000)
        ->and($upcomingUnbooked->fresh()?->price_per_seat)->toBe(55000)
        ->and($upcomingBooked->fresh()?->price_per_seat)->toBe(40000);
})->group('T-AD-10');

it('throws StaleModelException when updating pricing rules with stale updated_at', function (): void {
    $actor = pricingActionActor();
    $cinema = Cinema::factory()->create();
    $rule = PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Regular,
        'day_type' => DayType::Weekday,
        'price' => 45000,
    ]);

    expect(fn () => app(UpdatePricingRules::class)->handle($actor, $cinema, [
        'rules' => [
            ['studio_type' => 'regular', 'day_type' => 'weekday', 'price' => 50000],
        ],
        'updated_at' => $rule->updated_at?->subMinute()->toIso8601String(),
    ], Request::create('/admin/pricing-rules', 'PUT')))
        ->toThrow(StaleModelException::class);
})->group('T-AD-28');
