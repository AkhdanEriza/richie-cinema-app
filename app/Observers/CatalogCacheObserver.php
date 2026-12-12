<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Cinema;
use App\Models\Film;
use App\Models\Genre;
use App\Models\Showtime;
use App\Models\Studio;
use App\Support\CatalogCache;
use Illuminate\Database\Eloquent\Model;

final class CatalogCacheObserver
{
    public function __construct(
        private readonly CatalogCache $catalogCache,
    ) {}

    public function saved(Model $model): void
    {
        $this->invalidateFor($model);
    }

    public function deleted(Model $model): void
    {
        $this->invalidateFor($model);
    }

    public function restored(Model $model): void
    {
        $this->invalidateFor($model);
    }

    private function invalidateFor(Model $model): void
    {
        if ($model instanceof Film) {
            $this->catalogCache->invalidateFilm($model->id);

            return;
        }

        if ($model instanceof Cinema) {
            $this->catalogCache->invalidateCinema($model->id);

            return;
        }

        if ($model instanceof Studio) {
            $tags = ['home', 'cinemas', "cinema:{$model->cinema_id}"];
            $originalCinemaId = $model->getOriginal('cinema_id');
            if (is_numeric($originalCinemaId) && (int) $originalCinemaId !== $model->cinema_id) {
                $tags[] = 'cinema:'.(int) $originalCinemaId;
            }
            $this->catalogCache->invalidateAfterCommit($tags);

            return;
        }

        if ($model instanceof Showtime) {
            $tags = ['home', "cinema:{$model->cinema_id}", "film:{$model->film_id}"];
            $originalCinemaId = $model->getOriginal('cinema_id');
            $originalFilmId = $model->getOriginal('film_id');
            if (is_numeric($originalCinemaId) && (int) $originalCinemaId !== $model->cinema_id) {
                $tags[] = 'cinema:'.(int) $originalCinemaId;
            }
            if (is_numeric($originalFilmId) && (int) $originalFilmId !== $model->film_id) {
                $tags[] = 'film:'.(int) $originalFilmId;
            }
            $this->catalogCache->invalidateAfterCommit($tags);

            return;
        }

        if ($model instanceof Genre) {
            $this->catalogCache->invalidateGenres();
        }
    }
}
