<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Authorization\CinemaScope;
use App\Http\Resources\Admin\AdminStudioResource;
use App\Models\Cinema;
use App\Models\Studio;
use App\Support\EscapesLike;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

final class ListAdminStudios
{
    /**
     * @param  array{q: string|null, cinema: string|null, type: string|null, page: int, per_page: int, sort: string, direction: string}  $params
     * @return array{
     *     studios: array{
     *         data: list<array<string, mixed>>,
     *         meta: array{page: int, per_page: int, total: int, last_page: int},
     *     },
     *     filters: array{q: string|null, cinema: string|null, type: string|null, sort: string, direction: string, per_page: int},
     *     cinemas: list<array{slug: string, name: string}>,
     * }
     */
    public function handle(CinemaScope $scope, array $params): array
    {
        $sortColumn = match ($params['sort']) {
            'type' => 'type',
            'grid_rows' => 'grid_rows',
            default => 'name',
        };
        $direction = $params['direction'] === 'desc' ? 'desc' : 'asc';

        $query = Studio::query()
            ->forScope($scope)
            ->with('cinema')
            ->withCount([
                'seats',
                'seats as enabled_seats_count' => static fn (Builder $q): Builder => $q->where('is_enabled', true),
                'showtimes as showtimes_count' => static fn (Builder $q): Builder => $q->withoutGlobalScope(SoftDeletingScope::class),
                'showtimes as upcoming_showtimes_count' => static fn (Builder $q): Builder => $q->where('starts_at', '>=', now()),
            ]);

        if ($params['q'] !== null) {
            $query->where('name', 'like', EscapesLike::contains($params['q']));
        }

        if ($params['type'] !== null) {
            $query->where('type', $params['type']);
        }

        if ($scope->isAll() && $params['cinema'] !== null) {
            $cinemaSlug = $params['cinema'];
            $query->whereHas('cinema', static function (Builder $cinemaQuery) use ($cinemaSlug): void {
                $cinemaQuery->where('slug', $cinemaSlug);
            });
        }

        $paginator = $query
            ->orderBy($sortColumn, $direction)
            ->orderBy('id', $direction)
            ->paginate($params['per_page'], ['*'], 'page', $params['page']);

        $cinemas = $scope->isAll()
            ? array_values(
                Cinema::query()
                    ->orderBy('name')
                    ->get(['slug', 'name'])
                    ->map(static fn (Cinema $cinema): array => [
                        'slug' => $cinema->slug,
                        'name' => $cinema->name,
                    ])
                    ->all(),
            )
            : [];

        return [
            'studios' => [
                'data' => array_map(
                    static fn (Studio $studio): array => (new AdminStudioResource($studio))->resolve(),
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
                'cinema' => $scope->isAll() ? $params['cinema'] : null,
                'type' => $params['type'],
                'sort' => $params['sort'],
                'direction' => $direction,
                'per_page' => $params['per_page'],
            ],
            'cinemas' => $cinemas,
        ];
    }
}
