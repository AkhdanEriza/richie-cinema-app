<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Enums\StudioType;
use App\Http\Resources\FilmCardResource;
use App\Http\Resources\FilmDetailResource;
use App\Http\Resources\ShowtimeResource;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\Showtime;
use App\Support\CatalogCache;
use App\Support\ShowtimeSeatAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class GetFilmDetail
{
    public function __construct(
        private readonly CatalogCache $catalogCache,
        private readonly ShowtimeSeatAvailability $seatAvailability,
    ) {}

    /**
     * @param  array{
     *     date?: string|null,
     *     cinema?: string|null,
     *     studio_type?: string|null,
     * }  $filters
     * @return array{
     *     film: array<string, mixed>,
     *     showtimes: list<array<string, mixed>>,
     *     dates: list<string>,
     *     cinemas: list<array{slug: string, name: string}>,
     *     filters: array{
     *         date: string,
     *         cinema: string|null,
     *         studio_type: string|null,
     *         nearest_date: string|null,
     *     },
     * }
     */
    public function handle(string $filmSlug, array $filters): array
    {
        $nowUtc = CarbonImmutable::now('UTC');
        $todayWib = $nowUtc->setTimezone('Asia/Jakarta')->startOfDay();
        $todayWibString = $todayWib->toDateString();
        $maxDaysAhead = (int) config('richie_cinema.catalog_max_days_ahead', 30);
        $rangeEndUtc = $todayWib->addDays($maxDaysAhead + 1)->utc();

        $upcomingShowtimeConstraint = static function (Builder $query) use ($nowUtc): void {
            $query->where('starts_at', '>', $nowUtc)
                ->whereHas('cinema', static function (Builder $cinemaQuery): void {
                    $cinemaQuery->where('is_enabled', true);
                });
        };

        $film = Film::query()
            ->where('slug', $filmSlug)
            ->withExists(['showtimes as has_upcoming_showtimes' => $upcomingShowtimeConstraint])
            ->firstOrFail();

        $derivedStatus = FilmCardResource::resolveStatus($film);

        /** @var array<string, mixed> $filmData */
        $filmData = $this->catalogCache->remember(
            ['catalog', "film:{$film->id}"],
            "catalog:film:{$film->slug}",
            CatalogCache::FILM_TTL_SECONDS,
            static function () use ($film, $derivedStatus): array {
                $film->load(['genres' => static function (BelongsToMany $query): void {
                    $query->select(['genres.id', 'genres.slug', 'genres.name'])->orderBy('genres.name');
                }]);

                return FilmDetailResource::formatFilmDetail($film, $derivedStatus);
            },
        );
        $filmData['status'] = $derivedStatus;

        /** @var list<array{slug: string, name: string}> $cinemaOptions */
        $cinemaOptions = $this->catalogCache->remember(
            ['catalog', 'cinemas'],
            'catalog:cinema-options',
            CatalogCache::CINEMAS_TTL_SECONDS,
            static fn (): array => Cinema::query()
                ->where('is_enabled', true)
                ->orderBy('name')
                ->get(['slug', 'name'])
                ->map(static fn (Cinema $cinema): array => [
                    'slug' => $cinema->slug,
                    'name' => $cinema->name,
                ])
                ->values()
                ->all(),
        );

        $validCinemaSlugs = array_column($cinemaOptions, 'slug');
        $rawCinema = $filters['cinema'] ?? null;
        $activeCinemaSlug = $rawCinema !== null && in_array($rawCinema, $validCinemaSlugs, true)
            ? $rawCinema
            : null;
        $rawStudioType = $filters['studio_type'] ?? null;
        $activeStudioType = $rawStudioType !== null && StudioType::tryFrom($rawStudioType) !== null
            ? $rawStudioType
            : null;

        /** @var list<string> $availableDates */
        $availableDates = Showtime::query()
            ->where('film_id', $film->id)
            ->where('starts_at', '>', $nowUtc)
            ->where('starts_at', '<', $rangeEndUtc)
            ->whereHas('cinema', static function (Builder $query) use ($activeCinemaSlug): void {
                $query->where('is_enabled', true);

                if ($activeCinemaSlug !== null) {
                    $query->where('slug', $activeCinemaSlug);
                }
            })
            ->when($activeStudioType !== null, static function (Builder $query) use ($activeStudioType): void {
                $query->whereHas('studio', static function (Builder $studioQuery) use ($activeStudioType): void {
                    $studioQuery->where('type', $activeStudioType);
                });
            })
            ->selectRaw("DISTINCT DATE(CONVERT_TZ(starts_at, '+00:00', '+07:00')) as show_date")
            ->orderBy('show_date')
            ->pluck('show_date')
            ->filter(static fn (mixed $value): bool => is_string($value) && $value >= $todayWibString)
            ->values()
            ->all();

        $rawDate = $filters['date'] ?? null;
        $requestedDate = $rawDate !== null && $rawDate !== '' ? $rawDate : null;
        if ($requestedDate !== null) {
            $selectedDate = $requestedDate;
        } elseif (in_array($todayWibString, $availableDates, true)) {
            $selectedDate = $todayWibString;
        } else {
            $selectedDate = $availableDates[0] ?? $todayWibString;
        }

        $selectedDayWib = CarbonImmutable::createFromFormat('!Y-m-d', $selectedDate, 'Asia/Jakarta');
        $dayStartUtc = ($selectedDayWib ?? $todayWib)->startOfDay()->utc();
        $dayEndUtc = $dayStartUtc->addDay();

        $showtimes = Showtime::query()
            ->where('film_id', $film->id)
            ->where('starts_at', '>', $nowUtc)
            ->where('starts_at', '>=', $dayStartUtc)
            ->where('starts_at', '<', $dayEndUtc)
            ->whereHas('cinema', static function (Builder $query) use ($activeCinemaSlug): void {
                $query->where('is_enabled', true);

                if ($activeCinemaSlug !== null) {
                    $query->where('slug', $activeCinemaSlug);
                }
            })
            ->when($activeStudioType !== null, static function (Builder $query) use ($activeStudioType): void {
                $query->whereHas('studio', static function (Builder $studioQuery) use ($activeStudioType): void {
                    $studioQuery->where('type', $activeStudioType);
                });
            })
            ->with([
                'cinema' => static fn (BelongsTo $query) => $query->select(['id', 'slug', 'name']),
                'studio' => static fn (BelongsTo $query) => $query->select(['id', 'cinema_id', 'name', 'type']),
            ])
            ->orderBy('starts_at')
            ->get();

        /** @var list<int> $showtimeIds */
        $showtimeIds = $showtimes->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();
        $availabilityMap = $this->seatAvailability->forShowtimeIds($showtimeIds);

        $formattedShowtimes = array_values($showtimes->map(static function (Showtime $showtime) use ($availabilityMap, $nowUtc): array {
            $availability = $availabilityMap[$showtime->id] ?? [
                'available_seats' => 0,
                'total_seats' => 0,
                'is_almost_full' => false,
            ];

            return ShowtimeResource::formatShowtime(
                showtime: $showtime,
                availableSeats: $availability['available_seats'],
                isAlmostFull: $availability['is_almost_full'],
                referenceNowUtc: $nowUtc,
            );
        })->all());

        $nearestDate = null;
        if ($formattedShowtimes === [] && $availableDates !== []) {
            foreach ($availableDates as $candidateDate) {
                if ($candidateDate !== $selectedDate && $candidateDate >= $selectedDate) {
                    $nearestDate = $candidateDate;

                    break;
                }
            }

            if ($nearestDate === null && $availableDates[0] !== $selectedDate) {
                $nearestDate = $availableDates[0];
            }
        }

        return [
            'film' => $filmData,
            'showtimes' => $formattedShowtimes,
            'dates' => $availableDates,
            'cinemas' => $cinemaOptions,
            'filters' => [
                'date' => $selectedDate,
                'cinema' => $activeCinemaSlug,
                'studio_type' => $activeStudioType,
                'nearest_date' => $nearestDate,
            ],
        ];
    }
}
