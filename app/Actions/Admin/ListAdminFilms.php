<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Http\Resources\Admin\AdminFilmResource;
use App\Models\Film;
use App\Support\EscapesLike;

final class ListAdminFilms
{
    /**
     * @param  array{
     *     q: string|null,
     *     page: int,
     *     per_page: int,
     *     sort: string,
     *     direction: string,
     *     scope: string,
     * }  $params
     * @return array{
     *     films: array{
     *         data: list<array<string, mixed>>,
     *         meta: array{page: int, per_page: int, total: int, last_page: int},
     *     },
     *     filters: array{q: string|null, sort: string, direction: string, per_page: int, scope: string},
     * }
     */
    public function handle(array $params): array
    {
        $sortColumn = match ($params['sort']) {
            'title' => 'title',
            'duration_minutes' => 'duration_minutes',
            default => 'release_date',
        };
        $direction = $params['direction'] === 'asc' ? 'asc' : 'desc';

        $query = $params['scope'] === 'trashed' ? Film::onlyTrashed() : Film::query();

        if ($params['q'] !== null) {
            $query->where('title', 'like', EscapesLike::contains($params['q']));
        }

        $paginator = $query
            ->with('genres')
            ->withCount(['showtimes as upcoming_showtimes_count' => static function ($showtimes): void {
                $showtimes->where('starts_at', '>=', now());
            }])
            ->orderBy($sortColumn, $direction)
            ->orderBy('id', $direction)
            ->paginate($params['per_page'], ['*'], 'page', $params['page']);

        return [
            'films' => [
                'data' => array_map(
                    static fn (Film $film): array => (new AdminFilmResource($film))->resolve(),
                    array_values($paginator->items()),
                ),
                'meta' => [
                    'page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ],
            ],
            'filters' => [
                'q' => $params['q'],
                'sort' => $params['sort'],
                'direction' => $direction,
                'per_page' => $params['per_page'],
                'scope' => $params['scope'],
            ],
        ];
    }
}
