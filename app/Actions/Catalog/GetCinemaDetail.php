<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Http\Resources\CinemaResource;
use App\Http\Resources\FilmCardResource;
use App\Http\Resources\ShowtimeResource;
use App\Models\Cinema;
use App\Models\Showtime;
use App\Models\Studio;
use App\Support\CatalogCache;
use App\Support\ShowtimeSeatAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class GetCinemaDetail
{
    public function __construct(
        private readonly CatalogCache $catalogCache,
        private readonly ShowtimeSeatAvailability $seatAvailability,
    ) {}

    /**
     * @param  array{date?: string|null}  $filters
     * @return array{
     *     cinema: array<string, mixed>,
     *     films: list<array{film: array<string, mixed>, showtimes: list<array<string, mixed>>}>,
     *     dates: list<string>,
     *     filters: array{date: string, nearest_date: string|null},
     * }
     */
    public function handle(string $cinemaSlug, array $filters): array
    {
        $nowUtc = CarbonImmutable::now('UTC');
        $todayWib = $nowUtc->setTimezone('Asia/Jakarta')->startOfDay();
        $todayWibString = $todayWib->toDateString();
        $maxDaysAhead = (int) config('richie_cinema.catalog_max_days_ahead', 30);
        $rangeEndUtc = $todayWib->addDays($maxDaysAhead + 1)->utc();

        $cinema = Cinema::query()
            ->where('slug', $cinemaSlug)
            ->where('is_enabled', true)
            ->with(['studios' => static function (HasMany $query): void {
                $query->withCount(['seats as seat_count' => static function (Builder $seatQuery): void {
                    $seatQuery->where('is_enabled', true);
                }])->orderBy('name');
            }])
            ->firstOrFail();

        /** @var list<string> $availableDates */
        $availableDates = Showtime::query()
            ->where('cinema_id', $cinema->id)
            ->where('starts_at', '>', $nowUtc)
            ->where('starts_at', '<', $rangeEndUtc)
            ->whereHas('film')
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

        /** @var array<int, Studio> $studiosById */
        $studiosById = $cinema->studios->keyBy('id')->all();

        /** @var list<array{
         *     showtime_id: int,
         *     ulid: string,
         *     starts_at: string,
         *     ends_at: string,
         *     price_per_seat: int,
         *     studio: array{name: string, type: string},
         *     cinema: array{slug: string, name: string},
         *     film: array<string, mixed>,
         * }> $cachedEntries */
        $cachedEntries = $this->catalogCache->remember(
            ['catalog', 'showtimes', "cinema:{$cinema->id}"],
            "catalog:showtimes:{$cinema->slug}:{$selectedDate}",
            CatalogCache::SHOWTIMES_TTL_SECONDS,
            static function () use ($cinema, $dayStartUtc, $dayEndUtc, $studiosById): array {
                $showtimes = Showtime::query()
                    ->where('cinema_id', $cinema->id)
                    ->where('starts_at', '>=', $dayStartUtc)
                    ->where('starts_at', '<', $dayEndUtc)
                    ->whereHas('film')
                    ->with([
                        'film' => static function (BelongsTo $query): void {
                            $query->with(['genres' => static function (BelongsToMany $genreQuery): void {
                                $genreQuery->select(['genres.id', 'genres.slug', 'genres.name'])->orderBy('genres.name');
                            }]);
                        },
                    ])
                    ->orderBy('starts_at')
                    ->get();

                $entries = [];

                foreach ($showtimes as $showtime) {
                    $film = $showtime->film;
                    if ($film === null) {
                        continue;
                    }

                    $studio = $studiosById[$showtime->studio_id] ?? null;

                    $entries[] = [
                        'showtime_id' => $showtime->id,
                        'ulid' => $showtime->ulid,
                        'starts_at' => (string) $showtime->starts_at->utc()->toIso8601String(),
                        'ends_at' => (string) $showtime->ends_at->utc()->toIso8601String(),
                        'price_per_seat' => $showtime->price_per_seat,
                        'studio' => [
                            'name' => $studio !== null ? $studio->name : '',
                            'type' => $studio !== null ? $studio->type->value : 'regular',
                        ],
                        'cinema' => [
                            'slug' => $cinema->slug,
                            'name' => $cinema->name,
                        ],
                        'film' => FilmCardResource::formatFilm($film, 'now_showing'),
                    ];
                }

                return $entries;
            },
        );

        $upcomingEntries = array_values(array_filter(
            $cachedEntries,
            static fn (array $entry): bool => CarbonImmutable::parse($entry['starts_at'])->utc()->gt($nowUtc),
        ));

        $showtimeIds = array_map(
            static fn (array $entry): int => $entry['showtime_id'],
            $upcomingEntries,
        );
        $availabilityMap = $this->seatAvailability->forShowtimeIds($showtimeIds);

        /** @var array<string, array{film: array<string, mixed>, showtimes: list<array<string, mixed>>}> $groupedByFilm */
        $groupedByFilm = [];

        foreach ($upcomingEntries as $entry) {
            $filmSlug = (string) $entry['film']['slug'];

            if (! isset($groupedByFilm[$filmSlug])) {
                $groupedByFilm[$filmSlug] = [
                    'film' => $entry['film'],
                    'showtimes' => [],
                ];
            }

            $startsAtUtc = CarbonImmutable::parse($entry['starts_at'])->utc();
            $availability = $availabilityMap[$entry['showtime_id']] ?? [
                'available_seats' => 0,
                'total_seats' => 0,
                'is_almost_full' => false,
            ];

            $groupedByFilm[$filmSlug]['showtimes'][] = [
                'ulid' => $entry['ulid'],
                'starts_at' => $entry['starts_at'],
                'ends_at' => $entry['ends_at'],
                'price_per_seat' => $entry['price_per_seat'],
                'studio' => $entry['studio'],
                'cinema' => $entry['cinema'],
                'is_bookable' => ShowtimeResource::isBookable($startsAtUtc, $nowUtc),
                'available_seats' => $availability['available_seats'],
                'is_almost_full' => $availability['is_almost_full'],
            ];
        }

        $films = array_values($groupedByFilm);

        $nearestDate = null;
        if ($films === [] && $availableDates !== []) {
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
            'cinema' => CinemaResource::formatCinema($cinema),
            'films' => $films,
            'dates' => $availableDates,
            'filters' => [
                'date' => $selectedDate,
                'nearest_date' => $nearestDate,
            ],
        ];
    }
}
