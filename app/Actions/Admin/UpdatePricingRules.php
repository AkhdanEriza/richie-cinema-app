<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Enums\DayType;
use App\Enums\StudioType;
use App\Exceptions\StaleModelException;
use App\Models\Cinema;
use App\Models\PricingRule;
use App\Models\Showtime;
use App\Models\User;
use App\Pricing\PriceCalculator;
use App\Support\AuditDiff;
use App\Support\AuditLogger;
use App\Support\CatalogCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

final class UpdatePricingRules
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly PriceCalculator $priceCalculator,
        private readonly CatalogCache $catalogCache,
    ) {}

    /**
     * @param  array{
     *     rules: list<array{studio_type: string, day_type: string, price: int}>,
     *     apply_to_upcoming_showtimes?: bool|null,
     *     updated_at?: string|null,
     * }  $data
     * @return array{updated_showtimes_count: int}
     */
    public function handle(User $actor, Cinema $cinema, array $data, Request $request): array
    {
        return DB::transaction(function () use ($actor, $cinema, $data, $request): array {
            $lockedCinema = Cinema::query()->whereKey($cinema->id)->lockForUpdate()->firstOrFail();

            $existingRules = PricingRule::query()
                ->where('cinema_id', $lockedCinema->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $currentMaxUpdatedAt = null;
            /** @var array<string, PricingRule> $existingByKey */
            $existingByKey = [];
            /** @var array<string, mixed> $before */
            $before = [];

            foreach ($existingRules as $rule) {
                $key = $rule->studio_type->value.'.'.$rule->day_type->value;
                $existingByKey[$key] = $rule;
                $before[$key] = $rule->price;

                if (
                    $rule->updated_at !== null
                    && ($currentMaxUpdatedAt === null || $rule->updated_at->greaterThan($currentMaxUpdatedAt))
                ) {
                    $currentMaxUpdatedAt = $rule->updated_at;
                }
            }

            $expectedUpdatedAt = $data['updated_at'] ?? null;
            $this->assertMatrixFresh($currentMaxUpdatedAt, $expectedUpdatedAt);

            $now = now()->utc();
            $after = $before;

            foreach ($data['rules'] as $item) {
                $studioType = StudioType::from($item['studio_type']);
                $dayType = DayType::from($item['day_type']);
                $key = $studioType->value.'.'.$dayType->value;
                $price = $item['price'];

                if (isset($existingByKey[$key])) {
                    $rule = $existingByKey[$key];
                    $rule->price = $price;
                    $rule->updated_at = $now;
                    $rule->save();
                } else {
                    $rule = new PricingRule([
                        'cinema_id' => $lockedCinema->id,
                        'studio_type' => $studioType,
                        'day_type' => $dayType,
                        'price' => $price,
                    ]);
                    $rule->updated_at = $now;
                    $rule->save();
                    $existingByKey[$key] = $rule;
                }

                $after[$key] = $price;
            }

            $applyToUpcoming = ($data['apply_to_upcoming_showtimes'] ?? false) === true;
            $updatedShowtimesCount = 0;

            if ($applyToUpcoming) {
                $showtimes = Showtime::query()
                    ->with('studio')
                    ->where('cinema_id', $lockedCinema->id)
                    ->where('starts_at', '>=', $now)
                    ->whereNotExists(static function (QueryBuilder $sub): void {
                        $sub->selectRaw('1')
                            ->from('bookings')
                            ->whereColumn('bookings.showtime_id', 'showtimes.id');
                    })
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $cacheTags = [];

                foreach ($showtimes as $showtime) {
                    $studio = $showtime->studio;
                    if ($studio === null) {
                        continue;
                    }

                    $dayType = $this->priceCalculator->dayTypeFor($showtime->starts_at);
                    $key = $studio->type->value.'.'.$dayType->value;

                    if (! isset($after[$key]) || ! is_int($after[$key]) || $after[$key] === $showtime->price_per_seat) {
                        continue;
                    }

                    $showtime->price_per_seat = $after[$key];
                    $showtime->save();
                    $updatedShowtimesCount++;
                    $cacheTags[] = "film:{$showtime->film_id}";
                }

                if ($updatedShowtimesCount > 0) {
                    $this->catalogCache->invalidateAfterCommit([
                        'home',
                        "cinema:{$lockedCinema->id}",
                        ...$cacheTags,
                    ]);
                }
            }

            $diff = AuditDiff::between($before, $after);

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.pricing_rule_updated',
                actor: $actor,
                subjectType: Cinema::class,
                subjectId: $lockedCinema->id,
                cinemaId: $lockedCinema->id,
                request: $request,
                metadata: [
                    ...$diff,
                    'applied_to_upcoming_showtimes' => $applyToUpcoming,
                    'updated_showtimes_count' => $updatedShowtimesCount,
                ],
            );

            return [
                'updated_showtimes_count' => $updatedShowtimesCount,
            ];
        }, 3);
    }

    private function assertMatrixFresh(?CarbonImmutable $currentMaxUpdatedAt, ?string $expectedUpdatedAt): void
    {
        if ($currentMaxUpdatedAt === null) {
            if ($expectedUpdatedAt !== null && $expectedUpdatedAt !== '') {
                throw StaleModelException::default();
            }

            return;
        }

        if ($expectedUpdatedAt === null || $expectedUpdatedAt === '') {
            throw StaleModelException::default();
        }

        try {
            $expected = CarbonImmutable::parse($expectedUpdatedAt);
        } catch (Throwable) {
            throw StaleModelException::default();
        }

        if ($currentMaxUpdatedAt->utc()->getTimestamp() !== $expected->utc()->getTimestamp()) {
            throw StaleModelException::default();
        }
    }
}
