<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\UserRole;
use App\Http\Resources\Admin\AdminCustomerResource;
use App\Models\User;
use App\Support\EscapesLike;
use Illuminate\Database\Eloquent\Builder;

final class ListAdminCustomers
{
    /**
     * @param  array{
     *     q: string|null,
     *     status: string,
     *     verified: string,
     *     page: int,
     *     per_page: int,
     *     sort: string,
     *     direction: string,
     * }  $params
     * @return array{
     *     customers: array{
     *         data: list<array<string, mixed>>,
     *         meta: array{page: int, per_page: int, total: int, last_page: int},
     *     },
     *     filters: array{
     *         q: string|null,
     *         status: string,
     *         verified: string,
     *         sort: string,
     *         direction: string,
     *         per_page: int,
     *     },
     * }
     */
    public function handle(array $params): array
    {
        $sortColumn = match ($params['sort']) {
            'name' => 'name',
            'email' => 'email',
            'bookings_count' => 'bookings_count',
            default => 'created_at',
        };
        $direction = $params['direction'] === 'asc' ? 'asc' : 'desc';

        $query = User::query()
            ->where('role', UserRole::Customer->value)
            ->withCount('bookings');

        if ($params['q'] !== null) {
            $namePattern = EscapesLike::contains($params['q']);
            $emailPattern = EscapesLike::startsWith(strtolower($params['q']));
            $query->where(static function (Builder $searchQuery) use ($namePattern, $emailPattern): void {
                $searchQuery
                    ->where('name', 'like', $namePattern)
                    ->orWhere('email', 'like', $emailPattern);
            });
        }

        if ($params['status'] === 'active') {
            $query->whereNull('locked_at');
        } elseif ($params['status'] === 'locked') {
            $query->whereNotNull('locked_at');
        }

        if ($params['verified'] === 'verified') {
            $query->whereNotNull('email_verified_at');
        } elseif ($params['verified'] === 'unverified') {
            $query->whereNull('email_verified_at');
        }

        $paginator = $query
            ->orderBy($sortColumn, $direction)
            ->orderBy('id', $direction)
            ->paginate($params['per_page'], ['*'], 'page', $params['page']);

        return [
            'customers' => [
                'data' => array_map(
                    static fn (User $user): array => (new AdminCustomerResource($user))->resolve(),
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
                'status' => $params['status'],
                'verified' => $params['verified'],
                'sort' => $params['sort'],
                'direction' => $direction,
                'per_page' => $params['per_page'],
            ],
        ];
    }
}
