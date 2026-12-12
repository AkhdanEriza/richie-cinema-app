<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Http\Resources\FilmCardResource;
use App\Models\Film;
use App\Models\Genre;
use App\Support\CatalogCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class ListFilms
{
    private const int PER_PAGE = 12;

    public function __construct(
        private readonly CatalogCache $catalogCache,
    ) {}

    /**
     * @param  array{
     *     q?: string|null,
     *     genre?: string|null,
     *     status?: string|null,
     *     sort?: string,
     *     page?: int,
     * }  $filters
     * @return array{
     *     films: array{
     *         data: list<array<string, mixed>>,
     *         meta: array{page: int, per_page: int, total: int, last_page: int},
     *     },
     *     genres: list<array{slug: string, name: string}>,
     *     filters: array{
     *         q: string|null,
     *         genre: string|null,
     *         status: string|null,
     *         sort: string,
     *     },
     * }
     */
    public function handle(array $filters): array
    {
        $nowUtc = CarbonImmutable::now('UTC');
        $todayWib = $nowUtc->setTimezone('Asia/Jakarta')->toDateString();

        /** @var list<array{slug: string, name: string}> $genres */
        $genres = $this->catalogCache->remember(
            ['catalog', 'genres'],
            'catalog:genres',
            CatalogCache::GENRES_TTL_SECONDS,
            static fn (): array => Genre::query()
                ->orderBy('name')
                ->get(['slug', 'name'])
                ->map(static fn (Genre $genre): array => [
                    'slug' => $genre->slug,
                    'name' => $genre->name,
                ])
                ->values()
                ->all(),
        );

        $validGenreSlugs = array_column($genres, 'slug');

        $rawQuery = $filters['q'] ?? null;
        $searchQuery = $rawQuery !== null && $rawQuery !== '' ? $rawQuery : null;
        $rawGenre = $filters['genre'] ?? null;
        $activeGenre = $rawGenre !== null && in_array($rawGenre, $validGenreSlugs, true)
            ? $rawGenre
            : null;
        $rawStatus = $filters['status'] ?? null;
        $activeStatus = $rawStatus !== null && in_array($rawStatus, ['now', 'soon'], true)
            ? $rawStatus
            : null;
        $rawSort = $filters['sort'] ?? null;
        $activeSort = $rawSort !== null && in_array($rawSort, ['release_date', 'title'], true)
            ? $rawSort
            : 'release_date';
        $rawPage = $filters['page'] ?? 1;
        $page = $rawPage >= 1 ? $rawPage : 1;

        $upcomingShowtimeConstraint = static function (Builder $query) use ($nowUtc): void {
            $query->where('starts_at', '>', $nowUtc)
                ->whereHas('cinema', static function (Builder $cinemaQuery): void {
                    $cinemaQuery->where('is_enabled', true);
                });
        };

        $query = Film::query()
            ->withExists(['showtimes as has_upcoming_showtimes' => $upcomingShowtimeConstraint])
            ->with(['genres' => static function (BelongsToMany $relation): void {
                $relation->select(['genres.id', 'genres.slug', 'genres.name'])->orderBy('genres.name');
            }]);

        if ($searchQuery !== null) {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQuery);
            $query->where('title', 'like', '%'.$escaped.'%');
        }

        if ($activeGenre !== null) {
            $query->whereHas('genres', static function (Builder $genreQuery) use ($activeGenre): void {
                $genreQuery->where('genres.slug', $activeGenre);
            });
        }

        if ($activeStatus === 'now') {
            $query->whereHas('showtimes', $upcomingShowtimeConstraint);
        } elseif ($activeStatus === 'soon') {
            $query->whereDate('release_date', '>', $todayWib)
                ->whereDoesntHave('showtimes', $upcomingShowtimeConstraint);
        }

        if ($activeSort === 'title') {
            $query->orderBy('title')->orderByDesc('release_date');
        } else {
            $query->orderByDesc('release_date')->orderBy('title');
        }

        $paginator = $query->paginate(self::PER_PAGE, ['*'], 'page', $page);

        $items = array_values($paginator->getCollection()
            ->map(static fn (Film $film): array => FilmCardResource::formatFilm($film))
            ->all());

        return [
            'films' => [
                'data' => $items,
                'meta' => [
                    'page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ],
            ],
            'genres' => $genres,
            'filters' => [
                'q' => $searchQuery,
                'genre' => $activeGenre,
                'status' => $activeStatus,
                'sort' => $activeSort,
            ],
        ];
    }
}
