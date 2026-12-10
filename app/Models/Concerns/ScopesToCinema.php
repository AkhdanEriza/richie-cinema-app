<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Authorization\CinemaScope;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait ScopesToCinema
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    #[Scope]
    protected function forScope(Builder $query, CinemaScope $scope, string $column = 'cinema_id'): void
    {
        $scope->apply($query, $this->qualifyColumn($column));
    }
}
