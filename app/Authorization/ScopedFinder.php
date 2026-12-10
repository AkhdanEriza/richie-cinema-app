<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;

final class ScopedFinder
{
    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @return TModel
     */
    public function findByUlid(
        string $modelClass,
        CinemaScope $scope,
        string $ulid,
        string $cinemaColumn = 'cinema_id',
    ): Model {
        if (! Str::isUlid($ulid)) {
            throw (new ModelNotFoundException)->setModel($modelClass, [$ulid]);
        }

        $query = $modelClass::query();
        $model = $query->getModel();
        $scope->apply($query, $model->qualifyColumn($cinemaColumn));

        return $query->where($model->qualifyColumn('ulid'), $ulid)->firstOrFail();
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @return TModel
     */
    public function findBySlug(
        string $modelClass,
        CinemaScope $scope,
        string $slug,
        string $cinemaColumn = 'cinema_id',
    ): Model {
        if (trim($slug) === '') {
            throw (new ModelNotFoundException)->setModel($modelClass, [$slug]);
        }

        $query = $modelClass::query();
        $model = $query->getModel();
        $scope->apply($query, $model->qualifyColumn($cinemaColumn));

        return $query->where($model->qualifyColumn('slug'), $slug)->firstOrFail();
    }

    public function auditLog(CinemaScope $scope, int $id): AuditLog
    {
        return AuditLog::query()
            ->forScope($scope)
            ->whereKey($id)
            ->firstOrFail();
    }
}
