<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Authorization\CinemaScope;
use App\Enums\DayType;
use App\Enums\StudioType;
use App\Models\Cinema;
use App\Models\PricingRule;
use App\Models\Showtime;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class GetAdminPricingMatrix
{
    /**
     * @return array{
     *     cinemas: list<array{slug: string, name: string}>,
     *     selected_cinema: array{slug: string, name: string}|null,
     *     rules: list<array{studio_type: string, day_type: string, price: int|null}>,
     *     updated_at: string|null,
     *     upcoming_unbooked_showtimes_count: int,
     *     price_min: int,
     *     price_max: int,
     * }
     */
    public function handle(CinemaScope $scope, ?string $requestedCinemaSlug): array
    {
        $configuredMin = config('richie_cinema.price_min', 1000);
        $configuredMax = config('richie_cinema.price_max', 1000000);
        $priceMin = is_int($configuredMin) ? $configuredMin : 1000;
        $priceMax = is_int($configuredMax) ? $configuredMax : 1000000;

        $cinemasList = [];

        if ($scope->isAll()) {
            $allCinemas = Cinema::query()->orderBy('name')->get(['id', 'slug', 'name']);
            $cinemasList = array_values(
                $allCinemas
                    ->map(static fn (Cinema $cinema): array => [
                        'slug' => $cinema->slug,
                        'name' => $cinema->name,
                    ])
                    ->all(),
            );

            if ($requestedCinemaSlug !== null) {
                $selected = Cinema::query()->where('slug', $requestedCinemaSlug)->firstOrFail();
            } else {
                $selected = $allCinemas->first();
            }
        } else {
            $selected = Cinema::query()->whereKey($scope->cinemaId())->firstOrFail();
        }

        if ($selected === null) {
            return [
                'cinemas' => $cinemasList,
                'selected_cinema' => null,
                'rules' => [],
                'updated_at' => null,
                'upcoming_unbooked_showtimes_count' => 0,
                'price_min' => $priceMin,
                'price_max' => $priceMax,
            ];
        }

        $existingRules = PricingRule::query()
            ->where('cinema_id', $selected->id)
            ->get();

        $indexed = [];
        $maxUpdatedAt = null;

        foreach ($existingRules as $rule) {
            $indexed[$rule->studio_type->value.'.'.$rule->day_type->value] = $rule;

            if ($rule->updated_at !== null && ($maxUpdatedAt === null || $rule->updated_at->greaterThan($maxUpdatedAt))) {
                $maxUpdatedAt = $rule->updated_at;
            }
        }

        $matrix = [];
        foreach (StudioType::cases() as $studioType) {
            foreach (DayType::cases() as $dayType) {
                $existing = $indexed[$studioType->value.'.'.$dayType->value] ?? null;
                $matrix[] = [
                    'studio_type' => $studioType->value,
                    'day_type' => $dayType->value,
                    'price' => $existing?->price,
                ];
            }
        }

        $upcomingUnbookedCount = Showtime::query()
            ->where('cinema_id', $selected->id)
            ->where('starts_at', '>=', now())
            ->whereNotExists(static function (QueryBuilder $sub): void {
                $sub->selectRaw('1')
                    ->from('bookings')
                    ->whereColumn('bookings.showtime_id', 'showtimes.id');
            })
            ->count();

        return [
            'cinemas' => $cinemasList,
            'selected_cinema' => [
                'slug' => $selected->slug,
                'name' => $selected->name,
            ],
            'rules' => $matrix,
            'updated_at' => $maxUpdatedAt?->toIso8601String(),
            'upcoming_unbooked_showtimes_count' => $upcomingUnbookedCount,
            'price_min' => $priceMin,
            'price_max' => $priceMax,
        ];
    }
}
