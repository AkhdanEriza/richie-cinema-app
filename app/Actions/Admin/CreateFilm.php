<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Models\Film;
use App\Models\Genre;
use App\Models\User;
use App\Rules\PosterChoice;
use App\Support\AuditLogger;
use App\Support\FilmAuditSnapshot;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CreateFilm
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
     * }  $data
     */
    public function handle(User $actor, array $data, Request $request): Film
    {
        return retry(
            3,
            fn (): Film => DB::transaction(fn (): Film => $this->create($actor, $data, $request)),
            0,
            static fn (Throwable $exception): bool => $exception instanceof UniqueConstraintViolationException,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function create(User $actor, array $data, Request $request): Film
    {
        /** @var string $title */
        $title = $data['title'];
        /** @var list<string> $genreSlugs */
        $genreSlugs = $data['genres'];
        /** @var string $poster */
        $poster = $data['poster'];

        $film = new Film([
            'slug' => $this->uniqueSlug($title),
            'title' => $title,
            'synopsis' => $data['synopsis'],
            'duration_minutes' => $data['duration_minutes'],
            'age_rating' => $data['age_rating'],
            'release_date' => $data['release_date'],
            'poster_path' => PosterChoice::toPublicPath($poster),
            'trailer_url' => $data['trailer_url'] ?? null,
        ]);
        $film->save();

        $uniqueGenreSlugs = array_values(array_unique($genreSlugs));
        $genreIds = Genre::query()->whereIn('slug', $uniqueGenreSlugs)->pluck('id')->all();

        if (count($genreIds) !== count($uniqueGenreSlugs)) {
            throw ValidationException::withMessages([
                'genres' => [__('validation.exists', ['attribute' => 'genre'])],
            ]);
        }

        $film->genres()->sync($genreIds);
        $film->load('genres');

        $this->auditLogger->log(
            category: AuditCategory::Data,
            event: 'data.film_created',
            actor: $actor,
            subjectType: Film::class,
            subjectId: $film->id,
            request: $request,
            metadata: ['after' => FilmAuditSnapshot::of($film)],
        );

        return $film;
    }

    private function uniqueSlug(string $title): string
    {
        $base = rtrim(Str::limit(Str::slug($title), 150, ''), '-');
        $base = $base === '' ? 'film' : $base;

        $slug = $base;
        $suffix = 2;

        while (Film::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
