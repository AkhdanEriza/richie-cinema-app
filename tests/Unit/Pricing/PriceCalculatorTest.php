<?php

declare(strict_types=1);

use App\Enums\DayType;
use App\Enums\StudioType;
use App\Exceptions\PricingRuleNotFoundException;
use App\Models\Cinema;
use App\Models\PricingRule;
use App\Models\Studio;
use App\Pricing\PriceCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('distinguishes weekday and weekend using Asia/Jakarta WIB boundaries', function (): void {
    $calculator = new PriceCalculator;

    // 2026-12-11 is Friday in WIB. 16:59 UTC = 23:59 WIB Friday (weekday)
    // 17:00 UTC = 00:00 WIB Saturday (weekend)
    $fridayLateUtc = CarbonImmutable::parse('2026-12-11 16:59:00', 'UTC');
    $saturdayMidnightWibInUtc = CarbonImmutable::parse('2026-12-11 17:00:00', 'UTC');

    // 2026-12-13 is Sunday in WIB. 16:59 UTC = 23:59 WIB Sunday (weekend)
    // 17:00 UTC = 00:00 WIB Monday (weekday)
    $sundayLateUtc = CarbonImmutable::parse('2026-12-13 16:59:00', 'UTC');
    $mondayMidnightWibInUtc = CarbonImmutable::parse('2026-12-13 17:00:00', 'UTC');

    expect($calculator->dayTypeFor($fridayLateUtc))->toBe(DayType::Weekday)
        ->and($calculator->dayTypeFor($saturdayMidnightWibInUtc))->toBe(DayType::Weekend)
        ->and($calculator->dayTypeFor($sundayLateUtc))->toBe(DayType::Weekend)
        ->and($calculator->dayTypeFor($mondayMidnightWibInUtc))->toBe(DayType::Weekday);
});

it('calculates price from pricing_rules and throws when rule is missing', function (): void {
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->premier()->create();

    PricingRule::query()->create([
        'cinema_id' => $cinema->id,
        'studio_type' => StudioType::Premier,
        'day_type' => DayType::Weekday,
        'price' => 85000,
    ]);

    $calculator = new PriceCalculator;
    $weekdayUtc = CarbonImmutable::parse('2026-12-14 06:00:00', 'UTC'); // 13:00 WIB Monday
    $weekendUtc = CarbonImmutable::parse('2026-12-12 06:00:00', 'UTC'); // 13:00 WIB Saturday

    expect($calculator->calculate($studio, $weekdayUtc))->toBe(85000);

    expect(fn (): int => $calculator->calculate($studio, $weekendUtc))
        ->toThrow(PricingRuleNotFoundException::class);
});
