<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\UserRole;
use App\Http\Resources\Admin\AdminStaffResource;
use App\Models\Cinema;
use App\Models\User;
use App\Support\EscapesLike;
use Illuminate\Database\Eloquent\Builder;

final class ListAdminStaff
{
    /**
     * @param  array{
     *     q: string|null,
     *     role: string|null,
     *     cinema: string|null,
     *     status: string,
     *     page: int,
     *     per_page: int,
     *     sort: string,
     *     direction: string,
     * }  $params
     * @return array{
     *     staff: array{
     *         data: list<array<string, mixed>>,
     *         meta: array{page: int, per_page: int, total: int, last_page: int},
     *     },
     *     filters: array{
     *         q: string|null,
     *         role: string|null,
     *         cinema: string|null,
     *         status: string,
     *         sort: string,
     *         direction: string,
     *         per_page: int,
     *     },
     *     cinemas: list<array{slug: string, name: string}>,
     * }
     */
    public function handle(array $params): array
    {
        $sortColumn = match ($params['sort']) {
            'name' => 'name',
            'email' => 'email',
            'role' => 'role',
            default => 'created_at',
        };
        $direction = $params['direction'] === 'asc' ? 'asc' : 'desc';

        $query = User::query()
            ->whereIn('role', [
                UserRole::SuperAdmin->value,
                UserRole::CinemaAdmin->value,
                UserRole::Validator->value,
            ])
            ->with('cinemaStaff.cinema:id,slug,name');

        if ($params['q'] !== null) {
            $pattern = EscapesLike::contains($params['q']);
            $query->where(static function (Builder $searchQuery) use ($pattern): void {
                $searchQuery
                    ->where('name', 'like', $pattern)
                    ->orWhere('email', 'like', $pattern);
            });
        }

        if ($params['role'] !== null) {
            $query->where('role', $params['role']);
        }

        if ($params['cinema'] !== null) {
            $cinemaSlug = $params['cinema'];
            $query->whereHas('cinemaStaff.cinema', static function (Builder $cinemaQuery) use ($cinemaSlug): void {
                $cinemaQuery->where('slug', $cinemaSlug);
            });
        }

        if ($params['status'] === 'active') {
            $query->whereNull('locked_at')->whereNotNull('password');
        } elseif ($params['status'] === 'locked') {
            $query->whereNotNull('locked_at');
        } elseif ($params['status'] === 'pending_invitation') {
            $query->whereNull('locked_at')->whereNull('password');
        }

        $paginator = $query
            ->orderBy($sortColumn, $direction)
            ->orderBy('id', $direction)
            ->paginate($params['per_page'], ['*'], 'page', $params['page']);

        $cinemas = array_values(
            Cinema::query()
                ->orderBy('name')
                ->get(['slug', 'name'])
                ->map(static fn (Cinema $cinema): array => [
                    'slug' => $cinema->slug,
                    'name' => $cinema->name,
                ])
                ->all(),
        );

        return [
            'staff' => [
                'data' => array_map(
                    static fn (User $user): array => (new AdminStaffResource($user))->resolve(),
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
                'role' => $params['role'],
                'cinema' => $params['cinema'],
                'status' => $params['status'],
                'sort' => $params['sort'],
                'direction' => $direction,
                'per_page' => $params['per_page'],
            ],
            'cinemas' => $cinemas,
        ];
    }
}
