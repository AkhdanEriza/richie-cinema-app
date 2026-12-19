<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Authorization\CinemaScope;
use App\Enums\AuditCategory;
use App\Http\Resources\Admin\AdminAuditLogResource;
use App\Models\AuditLog;
use App\Models\Cinema;
use App\Rules\DateWib;
use Illuminate\Database\Eloquent\Builder;

final class ListAdminAuditLogs
{
    /**
     * @param  array{
     *     q: string|null,
     *     category: string|null,
     *     event: string|null,
     *     actor: string|null,
     *     cinema: string|null,
     *     from: string|null,
     *     to: string|null,
     *     page: int,
     *     per_page: int,
     *     sort: string,
     *     direction: string,
     * }  $params
     * @return array{
     *     audit_logs: array{
     *         data: list<array<string, mixed>>,
     *         meta: array{page: int, per_page: int, total: int, last_page: int},
     *     },
     *     filters: array{
     *         category: string|null,
     *         event: string|null,
     *         actor: string|null,
     *         cinema: string|null,
     *         from: string|null,
     *         to: string|null,
     *         sort: string,
     *         direction: string,
     *         per_page: int,
     *     },
     *     categories: list<string>,
     *     cinemas: list<array{slug: string, name: string}>,
     * }
     */
    public function handle(CinemaScope $scope, array $params): array
    {
        $sortColumn = match ($params['sort']) {
            'category' => 'category',
            'event' => 'event',
            default => 'occurred_at',
        };
        $direction = $params['direction'] === 'asc' ? 'asc' : 'desc';

        $query = AuditLog::query()
            ->forScope($scope)
            ->with(['actor:id,ulid,name,role', 'cinema:id,slug,name']);

        if ($scope->isAll()) {
            if ($params['category'] !== null) {
                $query->where('category', $params['category']);
            }

            if ($params['cinema'] !== null) {
                $cinemaSlug = $params['cinema'];
                $query->whereHas('cinema', static function (Builder $cinemaQuery) use ($cinemaSlug): void {
                    $cinemaQuery->where('slug', $cinemaSlug);
                });
            }
        } else {
            $query->where('category', AuditCategory::Data->value);
        }

        if ($params['event'] !== null) {
            $query->where('event', $params['event']);
        }

        if ($params['actor'] !== null) {
            $actorUlid = $params['actor'];
            $query->whereHas('actor', static function (Builder $actorQuery) use ($actorUlid): void {
                $actorQuery->where('ulid', $actorUlid);
            });
        }

        if ($params['from'] !== null) {
            $fromWib = DateWib::parse($params['from']);
            if ($fromWib !== null) {
                $query->where('occurred_at', '>=', $fromWib->startOfDay()->utc());
            }
        }

        if ($params['to'] !== null) {
            $toWib = DateWib::parse($params['to']);
            if ($toWib !== null) {
                $query->where('occurred_at', '<', $toWib->addDay()->startOfDay()->utc());
            }
        }

        $paginator = $query
            ->orderBy($sortColumn, $direction)
            ->orderBy('id', $direction)
            ->paginate($params['per_page'], ['*'], 'page', $params['page']);

        $includeIpAddress = $scope->isAll();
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

        $categories = $scope->isAll()
            ? array_map(static fn (AuditCategory $category): string => $category->value, AuditCategory::cases())
            : [AuditCategory::Data->value];

        return [
            'audit_logs' => [
                'data' => array_map(
                    static fn (AuditLog $log): array => (new AdminAuditLogResource($log))->withIpAddress($includeIpAddress)->resolve(),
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
                'category' => $scope->isAll() ? $params['category'] : AuditCategory::Data->value,
                'event' => $params['event'],
                'actor' => $params['actor'],
                'cinema' => $scope->isAll() ? $params['cinema'] : null,
                'from' => $params['from'],
                'to' => $params['to'],
                'sort' => $params['sort'],
                'direction' => $direction,
                'per_page' => $params['per_page'],
            ],
            'categories' => $categories,
            'cinemas' => $cinemas,
        ];
    }
}
