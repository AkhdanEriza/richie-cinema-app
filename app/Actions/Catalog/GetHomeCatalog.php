<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Http\Resources\CinemaResource;
use App\Http\Resources\FilmCardResource;
use App\Models\Cinema;
use App\Models\Film;
use App\Support\CatalogCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class GetHomeCatalog
{
    public function __construct(
        private readonly CatalogCache $catalogCache,
    ) {}

    /**
     * @return array{
     *     now_showing: list<array<string, mixed>>,
     *     coming_soon: list<array<string, mixed>>,
     *     cinemas: list<array<string, mixed>>,
     * }
     */
    public function handle(): array
    {
        $homeFilms = $this->catalogCache->remember(
            ['catalog', 'home'],
            'catalog:home',
            CatalogCache::HOME_TTL_SECONDS,
            function (): array {
                $nowUtc = CarbonImmutable::now('UTC');
                $todayWib = $nowUtc->setTimezone('Asia/Jakarta')->toDateString();

                $upcomingShowtimeConstraint = static function (Builder $query) use ($nowUtc): void {
                    $query->where('starts_at', '>', $nowUtc)
                        ->whereHas('cinema', static function (Builder $cinemaQuery): void {
                            $cinemaQuery->where('is_enabled', true);
                        });
                };

                $nowShowing = array_values(Film::query()
                    ->whereHas('showtimes', $upcomingShowtimeConstraint)
                    ->with(['genres' => static function (BelongsToMany $query): void {
                        $query->select(['genres.id', 'genres.slug', 'genres.name'])->orderBy('genres.name');
                    }])
                    ->orderByDesc('release_date')
                    ->orderBy('title')
                    ->limit(12)
                    ->get()
                    ->map(static fn (Film $film): array => FilmCardResource::formatFilm($film, 'now_showing'))
                    ->all());

                $comingSoon = array_values(Film::query()
                    ->whereDate('release_date', '>', $todayWib)
                    ->whereDoesntHave('showtimes', $upcomingShowtimeConstraint)
                    ->with(['genres' => static function (BelongsToMany $query): void {
                        $query->select(['genres.id', 'genres.slug', 'genres.name'])->orderBy('genres.name');
                    }])
                    ->orderBy('release_date')
                    ->orderBy('title')
                    ->limit(6)
                    ->get()
                    ->map(static fn (Film $film): array => FilmCardResource::formatFilm($film, 'coming_soon'))
                    ->all());

                return [
                    'now_showing' => $nowShowing,
                    'coming_soon' => $comingSoon,
                ];
            },
        );

        $cinemas = $this->catalogCache->remember(
            ['catalog', 'cinemas'],
            'catalog:cinemas',
            CatalogCache::CINEMAS_TTL_SECONDS,
            static function (): array {
                return array_values(Cinema::query()
                    ->where('is_enabled', true)
                    ->with(['studios' => static function (HasMany $query): void {
                        $query->withCount(['seats as seat_count' => static function (Builder $seatQuery): void {
                            $seatQuery->where('is_enabled', true);
                        }])->orderBy('name');
                    }])
                    ->orderBy('name')
                    ->get()
                    ->map(static fn (Cinema $cinema): array => CinemaResource::formatCinema($cinema))
                    ->all());
            },
        );

        return [
            'now_showing' => $homeFilms['now_showing'],
            'coming_soon' => $homeFilms['coming_soon'],
            'cinemas' => $cinemas,
        ];
    }
}
