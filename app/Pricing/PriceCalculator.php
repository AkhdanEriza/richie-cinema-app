<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Enums\DayType;
use App\Exceptions\PricingRuleNotFoundException;
use App\Models\PricingRule;
use App\Models\Studio;
use Carbon\CarbonImmutable;

final class PriceCalculator
{
    public function dayTypeFor(CarbonImmutable $startsAtUtc): DayType
    {
        $startsAtWib = $startsAtUtc->setTimezone('Asia/Jakarta');

        return $startsAtWib->isWeekend() ? DayType::Weekend : DayType::Weekday;
    }

    public function calculate(Studio $studio, CarbonImmutable $startsAtUtc): int
    {
        $dayType = $this->dayTypeFor($startsAtUtc);

        $price = PricingRule::query()
            ->where('cinema_id', $studio->cinema_id)
            ->where('studio_type', $studio->type->value)
            ->where('day_type', $dayType->value)
            ->value('price');

        if (! is_numeric($price) || (int) $price <= 0) {
            throw PricingRuleNotFoundException::forStudioAndDay($studio->cinema_id, $studio->type, $dayType);
        }

        return (int) $price;
    }
}
