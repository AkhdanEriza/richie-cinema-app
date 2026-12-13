<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Authorization\CinemaScope;
use App\Http\Resources\Admin\AdminCinemaResource;
use App\Models\Cinema;
use App\Support\EscapesLike;

final class ListAdminCinemas
{
    /**
     * @param  array{q: string|null, page: int, per_page: int, sort: string, direction: string}  $params
     * @return array{
     *     cinemas: array{
     *         data: list<array<string, mixed>>,
     *         meta: array{page: int, per_page: int, total: int, last_page: int},
     *     },
     *     filters: array{q: string|null, sort: string, direction: string, per_page: int},
     * }
     */
    public function handle(CinemaScope $scope, array $params): array
    {
        $sortColumn = $params['sort'] === 'city' ? 'city' : 'name';
        $direction = $params['direction'] === 'desc' ? 'desc' : 'asc';

        $query = Cinema::query()->forScope($scope);

        if ($params['q'] !== null) {
            $query->where('name', 'like', EscapesLike::contains($params['q']));
        }

        $paginator = $query
            ->withCount('studios')
            ->orderBy($sortColumn, $direction)
            ->orderBy('id', $direction)
            ->paginate($params['per_page'], ['*'], 'page', $params['page']);

        return [
            'cinemas' => [
                'data' => array_map(
                    static fn (Cinema $cinema): array => (new AdminCinemaResource($cinema))->resolve(),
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
            ],
        ];
    }
}
