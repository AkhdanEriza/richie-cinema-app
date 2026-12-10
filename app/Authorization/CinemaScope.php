<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use stdClass;

final readonly class CinemaScope
{
    private function __construct(
        private ?int $cinemaId,
    ) {}

    public static function for(User $user): self
    {
        return match ($user->role) {
            UserRole::SuperAdmin => self::all(),
            UserRole::CinemaAdmin, UserRole::Validator => self::cinema(
                self::resolveAssignedCinemaId($user) ?? throw new MissingCinemaAssignment,
            ),
            UserRole::Customer => throw new MissingCinemaAssignment('Peran pengguna tidak memiliki cakupan bioskop.'),
        };
    }

    public static function forOrNull(User $user): ?self
    {
        try {
            return self::for($user);
        } catch (MissingCinemaAssignment) {
            return null;
        }
    }

    public static function all(): self
    {
        return new self(null);
    }

    public static function cinema(int $id): self
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('Cinema ID must be a positive integer.');
        }

        return new self($id);
    }

    public function isAll(): bool
    {
        return $this->cinemaId === null;
    }

    public function cinemaId(): ?int
    {
        return $this->cinemaId;
    }

    public function allowsCinema(int $cinemaId): bool
    {
        if ($cinemaId <= 0) {
            return false;
        }

        return $this->isAll() || $this->cinemaId === $cinemaId;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function apply(Builder $query, string $column = 'cinema_id'): Builder
    {
        if ($this->isAll()) {
            return $query;
        }

        $baseQuery = $query->getQuery();

        $hasTopLevelOr = array_any(
            $baseQuery->wheres,
            static function (mixed $where): bool {
                if (! is_array($where)) {
                    return false;
                }

                $boolean = strtolower(is_string($where['boolean'] ?? null) ? $where['boolean'] : '');

                return $boolean === 'or' || str_starts_with($boolean, 'or ');
            },
        );

        if ($hasTopLevelOr) {
            $nested = $baseQuery->forNestedWhere();
            $nested->wheres = $baseQuery->wheres;
            $nested->bindings['where'] = $baseQuery->bindings['where'];

            $baseQuery->wheres = [];
            $baseQuery->bindings['where'] = [];
            $baseQuery->addNestedWhereQuery($nested, 'and');
        }

        return $query->where($column, $this->cinemaId);
    }

    private static function resolveAssignedCinemaId(User $user): ?int
    {
        if ($user->relationLoaded('cinemaStaff')) {
            $assignment = $user->getRelation('cinemaStaff');

            $rawCinemaId = match (true) {
                $assignment instanceof Model => $assignment->getAttributes()['cinema_id'] ?? null,
                $assignment instanceof stdClass && isset($assignment->cinema_id) => $assignment->cinema_id,
                default => null,
            };

            return is_numeric($rawCinemaId) && (int) $rawCinemaId > 0
                ? (int) $rawCinemaId
                : null;
        }

        // Guard until cinema_staff table is migrated.
        if (! $user->exists || ! Schema::hasTable('cinema_staff')) {
            return null;
        }

        $cinemaId = DB::table('cinema_staff')
            ->where('user_id', $user->id)
            ->value('cinema_id');

        return is_numeric($cinemaId) && (int) $cinemaId > 0
            ? (int) $cinemaId
            : null;
    }
}
