<?php

declare(strict_types=1);

use App\Actions\Admin\CreateFilm;
use App\Actions\Admin\DeleteFilm;
use App\Actions\Admin\ListAdminFilms;
use App\Actions\Admin\RestoreFilm;
use App\Actions\Admin\UpdateFilm;
use App\Enums\UserRole;
use App\Exceptions\AdminRuleViolation;
use App\Exceptions\StaleModelException;
use App\Models\AuditLog;
use App\Models\Film;
use App\Models\Genre;
use App\Models\Showtime;
use App\Models\User;
use App\Rules\PosterChoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @return array<string, mixed>
 */
function b5FilmPayload(string $title = 'Langit Setelah Hujan'): array
{
    return [
        'title' => $title,
        'synopsis' => 'Dua sahabat lama bertemu lagi di stasiun kecil.',
        'duration_minutes' => 110,
        'age_rating' => '13+',
        'release_date' => '2026-12-20',
        'genres' => ['drama', 'romantis'],
        'poster' => PosterChoice::availableFiles()[0],
        'trailer_url' => 'https://youtu.be/dQw4w9WgXcQ',
    ];
}

function b5SuperAdmin(): User
{
    return User::factory()->withRole(UserRole::SuperAdmin)->create();
}

beforeEach(function (): void {
    Genre::query()->create(['slug' => 'drama', 'name' => 'Drama']);
    Genre::query()->create(['slug' => 'romantis', 'name' => 'Romantis']);
    Genre::query()->create(['slug' => 'aksi', 'name' => 'Aksi']);
});

it('creates a film with a unique slug, local poster path, genres, and an audit record', function (): void {
    $actor = b5SuperAdmin();
    $action = app(CreateFilm::class);

    $first = $action->handle($actor, b5FilmPayload(), Request::create('/'));
    $second = $action->handle($actor, b5FilmPayload(), Request::create('/'));

    $second->delete();
    $third = $action->handle($actor, b5FilmPayload(), Request::create('/'));

    expect($first->slug)->toBe('langit-setelah-hujan')
        ->and($second->slug)->toBe('langit-setelah-hujan-2')
        ->and($third->slug)->toBe('langit-setelah-hujan-3')
        ->and($first->poster_path)->toStartWith('/images/posters/')
        ->and($first->genres()->pluck('slug')->sort()->values()->all())->toBe(['drama', 'romantis']);

    $audit = AuditLog::query()->where('event', 'data.film_created')->orderBy('id')->firstOrFail();

    expect($audit->actor_user_id)->toBe($actor->id)
        ->and($audit->subject_id)->toBe($first->id)
        ->and($audit->metadata['after']['slug'] ?? null)->toBe('langit-setelah-hujan')
        ->and($audit->metadata['after']['genres'] ?? null)->toBe(['drama', 'romantis'])
        ->and($audit->metadata['after'])->not->toHaveKey('synopsis');
})->group('T-AD-01');

it('updates a film, keeps the slug, syncs genres, and audits only changed fields', function (): void {
    $actor = b5SuperAdmin();
    $film = app(CreateFilm::class)->handle($actor, b5FilmPayload(), Request::create('/'));
    $showtime = Showtime::factory()->for($film)->create([
        'starts_at' => now()->addDays(2)->startOfHour(),
        'ends_at' => now()->addDays(2)->startOfHour()->addMinutes(110),
    ]);
    $originalEndsAt = $showtime->ends_at->toIso8601String();

    $this->travel(5)->seconds();

    $payload = b5FilmPayload('Judul Baru Sekali');
    $payload['duration_minutes'] = 140;
    $payload['genres'] = ['aksi'];
    $payload['updated_at'] = $film->updated_at?->toIso8601String();

    $updated = app(UpdateFilm::class)->handle($actor, $film, $payload, Request::create('/'));

    expect($updated->slug)->toBe('langit-setelah-hujan')
        ->and($updated->title)->toBe('Judul Baru Sekali')
        ->and($updated->duration_minutes)->toBe(140)
        ->and($updated->genres()->pluck('slug')->all())->toBe(['aksi'])
        ->and($showtime->fresh()?->ends_at?->toIso8601String())->toBe($originalEndsAt);

    $audit = AuditLog::query()->where('event', 'data.film_updated')->firstOrFail();

    expect($audit->metadata['before'])->toEqual([
        'title' => 'Langit Setelah Hujan',
        'duration_minutes' => 110,
        'genres' => ['drama', 'romantis'],
    ])
        ->and($audit->metadata['after'])->toEqual([
            'title' => 'Judul Baru Sekali',
            'duration_minutes' => 140,
            'genres' => ['aksi'],
        ]);
})->group('T-AD-01');

it('rejects an update that carries a stale updated_at', function (): void {
    $actor = b5SuperAdmin();
    $film = app(CreateFilm::class)->handle($actor, b5FilmPayload(), Request::create('/'));
    $staleToken = $film->updated_at?->toIso8601String();

    $this->travel(5)->seconds();
    $payload = b5FilmPayload('Perubahan Pertama');
    $payload['updated_at'] = $staleToken;
    app(UpdateFilm::class)->handle($actor, $film, $payload, Request::create('/'));

    $this->travel(5)->seconds();
    $stalePayload = b5FilmPayload('Perubahan Kedua');
    $stalePayload['updated_at'] = $staleToken;

    expect(fn () => app(UpdateFilm::class)->handle($actor, $film, $stalePayload, Request::create('/')))
        ->toThrow(StaleModelException::class);

    expect(Film::query()->whereKey($film->id)->value('title'))->toBe('Perubahan Pertama');
})->group('T-AD-28');

it('refuses to delete a film with upcoming showtimes and soft deletes then restores otherwise', function (): void {
    $actor = b5SuperAdmin();
    $film = Film::factory()->create();
    $upcoming = Showtime::factory()->for($film)->create(['starts_at' => now()->addDays(2)]);

    try {
        app(DeleteFilm::class)->handle($actor, $film, Request::create('/'));
        $this->fail('Expected AdminRuleViolation was not thrown.');
    } catch (AdminRuleViolation $exception) {
        expect($exception->getMessage())->toContain('1 jadwal mendatang');
    }

    expect($film->fresh())->not->toBeNull();

    $upcoming->delete();
    Showtime::factory()->for($film)->create(['starts_at' => now()->subDays(3)]);

    app(DeleteFilm::class)->handle($actor, $film, Request::create('/'));

    expect(Film::query()->whereKey($film->id)->exists())->toBeFalse()
        ->and(Film::onlyTrashed()->whereKey($film->id)->exists())->toBeTrue();

    $this->get(route('films.show', ['film' => $film->slug]))->assertNotFound();

    app(RestoreFilm::class)->handle($actor, $film, Request::create('/'));

    expect(Film::query()->whereKey($film->id)->exists())->toBeTrue();
    $this->get(route('films.show', ['film' => $film->slug]))->assertOk();

    expect(AuditLog::query()->whereIn('event', ['data.film_deleted', 'data.film_restored'])->count())->toBe(2);
})->group('T-AD-03', 'T-AD-04');

it('lists films with escaped search, whitelisted sort, trashed scope, and a constant query count', function (): void {
    Film::factory()->create(['title' => '100% Cinta', 'release_date' => '2026-01-01']);
    Film::factory()->create(['title' => '100 Hari Cinta', 'release_date' => '2026-02-01']);
    Film::factory()->trashed()->create(['title' => 'Film Terhapus']);

    $params = [
        'q' => null,
        'page' => 1,
        'per_page' => 10,
        'sort' => 'title',
        'direction' => 'asc',
        'scope' => 'active',
    ];

    $titles = static fn (array $result): array => array_column($result['films']['data'], 'title');

    $all = app(ListAdminFilms::class)->handle($params);
    expect($titles($all))->toBe(['100 Hari Cinta', '100% Cinta']);

    $escaped = app(ListAdminFilms::class)->handle([...$params, 'q' => '100%']);
    expect($titles($escaped))->toBe(['100% Cinta']);

    $trashed = app(ListAdminFilms::class)->handle([...$params, 'scope' => 'trashed']);
    expect($titles($trashed))->toBe(['Film Terhapus'])
        ->and($trashed['films']['data'][0]['is_deleted'])->toBeTrue();

    $countQueries = static function () use ($params): int {
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        app(ListAdminFilms::class)->handle($params);

        return $queries;
    };

    $small = $countQueries();
    Film::factory()->count(8)->create();
    $large = $countQueries();

    expect($large)->toBe($small);
})->group('T-AD-29');

it('rolls back film creation if any submitted genre slug is missing', function (): void {
    $actor = b5SuperAdmin();

    $payload = b5FilmPayload('Film Batal Genre');
    $payload['genres'] = ['drama', 'genre-hilang'];

    expect(fn () => app(CreateFilm::class)->handle($actor, $payload, Request::create('/')))
        ->toThrow(ValidationException::class);

    expect(Film::withTrashed()->where('slug', 'film-batal-genre')->exists())->toBeFalse();
})->group('T-AD-01');
