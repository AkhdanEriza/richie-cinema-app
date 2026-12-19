<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Authorization\CinemaScope;
use App\Models\Film;
use App\Models\PricingRule;
use App\Models\Showtime;
use App\Models\Studio;
use App\Rules\DateWib;
use Illuminate\Database\Eloquent\SoftDeletingScope;

final class GetShowtimeFormOptions
{
    /**
     * @return array{
     *     films: list<array{slug: string, title: string, duration_minutes: int, release_date: string, is_deleted: bool}>,
     *     studios: list<array{ulid: string, name: string, type: string, cinema: array{slug: string, name: string}}>,
     *     pricing_rules: list<array{cinema_slug: string, studio_type: string, day_type: string, price: int}>,
     *     studio_day_showtimes: list<array{ulid: string, film_title: string, starts_at: string, ends_at: string}>,
     *     cleaning_gap_minutes: int,
     *     max_days_ahead: int,
     *     price_min: int,
     *     price_max: int,
     * }
     */
    public function handle(
        CinemaScope $scope,
        ?Showtime $editingShowtime = null,
        ?string $previewStudioUlid = null,
        ?string $previewDateWib = null,
    ): array {
        $filmModels = Film::query()
            ->orderBy('title')
            ->get(['id', 'slug', 'title', 'duration_minutes', 'release_date', 'deleted_at']);

        if ($editingShowtime !== null && ! $filmModels->contains('id', $editingShowtime->film_id)) {
            $existingFilm = Film::withTrashed()
                ->whereKey($editingShowtime->film_id)
                ->first(['id', 'slug', 'title', 'duration_minutes', 'release_date', 'deleted_at']);

            if ($existingFilm instanceof Film) {
                $filmModels->push($existingFilm);
            }
        }

        $films = array_values(
            $filmModels
                ->map(static fn (Film $film): array => [
                    'slug' => $film->slug,
                    'title' => $film->title,
                    'duration_minutes' => $film->duration_minutes,
                    'release_date' => $film->release_date->toDateString(),
                    'is_deleted' => $film->trashed(),
                ])
                ->all(),
        );

        $studioModels = Studio::query()
            ->forScope($scope)
            ->with('cinema:id,slug,name')
            ->orderBy('cinema_id')
            ->orderBy('name')
            ->get(['id', 'cinema_id', 'ulid', 'name', 'type']);

        $cinemaSlugById = [];
        $studios = [];
        foreach ($studioModels as $studio) {
            $cinemaSlug = $studio->cinema->slug ?? '';
            $cinemaSlugById[$studio->cinema_id] = $cinemaSlug;

            $studios[] = [
                'ulid' => $studio->ulid,
                'name' => $studio->name,
                'type' => $studio->type->value,
                'cinema' => [
                    'slug' => $cinemaSlug,
                    'name' => $studio->cinema->name ?? '',
                ],
            ];
        }

        $cinemaIds = array_keys($cinemaSlugById);
        $pricingRules = $cinemaIds === []
            ? []
            : array_values(
                PricingRule::query()
                    ->whereIn('cinema_id', $cinemaIds)
                    ->get(['cinema_id', 'studio_type', 'day_type', 'price'])
                    ->map(static fn (PricingRule $rule): array => [
                        'cinema_slug' => $cinemaSlugById[$rule->cinema_id] ?? '',
                        'studio_type' => $rule->studio_type->value,
                        'day_type' => $rule->day_type->value,
                        'price' => $rule->price,
                    ])
                    ->all(),
            );

        $resolvedPreviewStudioUlid = $previewStudioUlid;
        $resolvedPreviewDateWib = $previewDateWib;

        if ($editingShowtime !== null) {
            $editingStudio = $studioModels->firstWhere('id', $editingShowtime->studio_id);
            if ($resolvedPreviewStudioUlid === null && $editingStudio instanceof Studio) {
                $resolvedPreviewStudioUlid = $editingStudio->ulid;
            }
            if ($resolvedPreviewDateWib === null) {
                $resolvedPreviewDateWib = $editingShowtime->starts_at->setTimezone('Asia/Jakarta')->toDateString();
            }
        }

        $studioDayShowtimes = [];
        if ($resolvedPreviewStudioUlid !== null && $resolvedPreviewDateWib !== null) {
            $previewStudio = $studioModels->firstWhere('ulid', strtolower($resolvedPreviewStudioUlid));
            $previewDay = DateWib::parse($resolvedPreviewDateWib);

            if ($previewStudio instanceof Studio && $previewDay !== null) {
                $rangeStartUtc = $previewDay->subDay()->startOfDay()->utc();
                $rangeEndUtc = $previewDay->addDays(2)->startOfDay()->utc();

                $previewQuery = Showtime::query()
                    ->forScope($scope)
                    ->where('studio_id', $previewStudio->id)
                    ->where('starts_at', '>=', $rangeStartUtc)
                    ->where('starts_at', '<', $rangeEndUtc)
                    ->with([
                        'film' => static fn ($filmQuery) => $filmQuery
                            ->withoutGlobalScope(SoftDeletingScope::class)
                            ->select(['id', 'title']),
                    ])
                    ->orderBy('starts_at')
                    ->limit(50);

                if ($editingShowtime !== null) {
                    $previewQuery->whereKeyNot($editingShowtime->id);
                }

                $studioDayShowtimes = array_values(
                    $previewQuery
                        ->get(['id', 'ulid', 'film_id', 'starts_at', 'ends_at'])
                        ->map(static fn (Showtime $showtime): array => [
                            'ulid' => $showtime->ulid,
                            'film_title' => $showtime->film->title ?? 'Film dihapus',
                            'starts_at' => $showtime->starts_at->utc()->toIso8601String(),
                            'ends_at' => $showtime->ends_at->utc()->toIso8601String(),
                        ])
                        ->all(),
                );
            }
        }

        return [
            'films' => $films,
            'studios' => $studios,
            'pricing_rules' => $pricingRules,
            'studio_day_showtimes' => $studioDayShowtimes,
            'cleaning_gap_minutes' => (int) config('richie_cinema.showtime_cleaning_gap_minutes', 15),
            'max_days_ahead' => (int) config('richie_cinema.showtime_max_days_ahead', 90),
            'price_min' => (int) config('richie_cinema.price_min', 1000),
            'price_max' => (int) config('richie_cinema.price_max', 1000000),
        ];
    }
}
