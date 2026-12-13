<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Models\Film;
use App\Models\Genre;
use App\Models\User;
use App\Rules\PosterChoice;
use App\Support\AuditDiff;
use App\Support\AuditLogger;
use App\Support\FilmAuditSnapshot;
use App\Support\OptimisticLock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateFilm
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     title: string,
     *     synopsis: string,
     *     duration_minutes: int,
     *     age_rating: string,
     *     release_date: string,
     *     genres: list<string>,
     *     poster: string,
     *     trailer_url?: string|null,
     *     updated_at: string,
     * }  $data
     */
    public function handle(User $actor, Film $film, array $data, Request $request): Film
    {
        return DB::transaction(function () use ($actor, $film, $data, $request): Film {
            $locked = Film::query()->whereKey($film->id)->lockForUpdate()->firstOrFail();

            OptimisticLock::assertFresh($locked, $data['updated_at']);

            $locked->load('genres');
            $before = FilmAuditSnapshot::of($locked);

            $locked->fill([
                'title' => $data['title'],
                'synopsis' => $data['synopsis'],
                'duration_minutes' => $data['duration_minutes'],
                'age_rating' => $data['age_rating'],
                'release_date' => $data['release_date'],
                'poster_path' => PosterChoice::toPublicPath($data['poster']),
                'trailer_url' => $data['trailer_url'] ?? null,
            ]);
            $locked->updated_at = now();
            $locked->save();

            $uniqueGenreSlugs = array_values(array_unique($data['genres']));
            $genreIds = Genre::query()->whereIn('slug', $uniqueGenreSlugs)->pluck('id')->all();

            if (count($genreIds) !== count($uniqueGenreSlugs)) {
                throw ValidationException::withMessages([
                    'genres' => [__('validation.exists', ['attribute' => 'genre'])],
                ]);
            }

            $locked->genres()->sync($genreIds);
            $locked->load('genres');

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.film_updated',
                actor: $actor,
                subjectType: Film::class,
                subjectId: $locked->id,
                request: $request,
                metadata: AuditDiff::between($before, FilmAuditSnapshot::of($locked)),
            );

            return $locked;
        });
    }
}
