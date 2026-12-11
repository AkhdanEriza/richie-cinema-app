<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * @return array<string, object{COLUMN_NAME: string, COLUMN_TYPE: string, IS_NULLABLE: string, COLUMN_DEFAULT: string|null}>
 */
function catalogTableColumns(string $table): array
{
    /** @var list<object{COLUMN_NAME: string, COLUMN_TYPE: string, IS_NULLABLE: string, COLUMN_DEFAULT: string|null}> $columns */
    $columns = DB::select(
        'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        [$table],
    );

    $map = [];
    foreach ($columns as $column) {
        $map[$column->COLUMN_NAME] = $column;
    }

    return $map;
}

/**
 * @return list<list<string>>
 */
function catalogTableIndexColumns(string $table): array
{
    return array_map(
        static fn (array $index): array => $index['columns'],
        Schema::getIndexes($table),
    );
}

it('creates cinemas table and enforces audit_logs cinema_id foreign key', function (): void {
    $columns = catalogTableColumns('cinemas');

    expect($columns)->toHaveKeys([
        'id',
        'slug',
        'name',
        'city',
        'address',
        'phone',
        'is_enabled',
        'created_at',
        'updated_at',
    ])
        ->and($columns['slug']->COLUMN_TYPE)->toBe('varchar(100)')
        ->and($columns['name']->COLUMN_TYPE)->toBe('varchar(120)')
        ->and($columns['city']->COLUMN_TYPE)->toBe('varchar(80)')
        ->and($columns['address']->COLUMN_TYPE)->toBe('varchar(255)')
        ->and($columns['phone']->IS_NULLABLE)->toBe('YES')
        ->and($columns['is_enabled']->COLUMN_TYPE)->toBe('tinyint(1)')
        ->and($columns['is_enabled']->COLUMN_DEFAULT)->toBe('1');

    expect(catalogTableIndexColumns('cinemas'))->toContain(['slug']);

    $now = now();
    $cinemaId = DB::table('cinemas')->insertGetId([
        'slug' => 'aeon-deltamas-xxi',
        'name' => 'AEON Mall Deltamas XXI',
        'city' => 'Cikarang Pusat',
        'address' => 'Jl. Deltamas Boulevard',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    expect(fn (): int => DB::table('cinemas')->insertGetId([
        'slug' => 'aeon-deltamas-xxi',
        'name' => 'Duplicate Cinema',
        'city' => 'Cikarang',
        'address' => 'Jl. Duplicate',
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    expect(fn (): bool => DB::table('audit_logs')->insert([
        'occurred_at' => $now,
        'category' => 'data',
        'event' => 'data.missing_cinema',
        'cinema_id' => 999999,
        'created_at' => $now,
    ]))->toThrow(QueryException::class);

    DB::table('audit_logs')->insert([
        'occurred_at' => $now,
        'category' => 'data',
        'event' => 'data.cinema_referenced',
        'cinema_id' => $cinemaId,
        'created_at' => $now,
    ]);

    expect(fn (): int => DB::table('cinemas')->where('id', $cinemaId)->delete())
        ->toThrow(QueryException::class);
});

it('creates cinema_staff table with unique user_id and cascade/restrict delete rules', function (): void {
    $columns = catalogTableColumns('cinema_staff');

    expect($columns)->toHaveKeys(['id', 'user_id', 'cinema_id', 'created_at', 'updated_at'])
        ->and(catalogTableIndexColumns('cinema_staff'))->toContain(['user_id']);

    $now = now();
    $cinemaId = DB::table('cinemas')->insertGetId([
        'slug' => 'cgv-jababeka',
        'name' => 'CGV Living Plaza Jababeka',
        'city' => 'Cikarang Utara',
        'address' => 'Jl. Niaga Raya',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $secondCinemaId = DB::table('cinemas')->insertGetId([
        'slug' => 'cinepolis-lippo',
        'name' => 'Cinépolis Mall Lippo Cikarang',
        'city' => 'Cikarang Selatan',
        'address' => 'Jl. MH Thamrin',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $staffUser = User::factory()->withRole(UserRole::CinemaAdmin)->create();

    DB::table('cinema_staff')->insert([
        'user_id' => $staffUser->id,
        'cinema_id' => $cinemaId,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    expect(fn (): bool => DB::table('cinema_staff')->insert([
        'user_id' => $staffUser->id,
        'cinema_id' => $secondCinemaId,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    expect(fn (): int => DB::table('cinemas')->where('id', $cinemaId)->delete())
        ->toThrow(QueryException::class);

    DB::table('users')->where('id', $staffUser->id)->delete();

    expect(DB::table('cinema_staff')->where('user_id', $staffUser->id)->exists())->toBeFalse();
});

it('creates studios, seats, and pricing_rules with check constraints, unique indexes, and foreign keys', function (): void {
    $studioColumns = catalogTableColumns('studios');
    expect($studioColumns)->toHaveKeys([
        'id',
        'ulid',
        'cinema_id',
        'name',
        'type',
        'grid_rows',
        'grid_cols',
        'created_at',
        'updated_at',
    ])
        ->and($studioColumns['ulid']->COLUMN_TYPE)->toBe('char(26)')
        ->and($studioColumns['type']->COLUMN_DEFAULT)->toBe('regular')
        ->and(catalogTableIndexColumns('studios'))
        ->toContain(['ulid'])
        ->toContain(['cinema_id', 'name'])
        ->toContain(['id', 'cinema_id']);

    $seatColumns = catalogTableColumns('seats');
    expect($seatColumns)->toHaveKeys([
        'id',
        'studio_id',
        'row_label',
        'number',
        'grid_row',
        'grid_col',
        'is_enabled',
        'created_at',
        'updated_at',
    ])
        ->and($seatColumns['is_enabled']->COLUMN_DEFAULT)->toBe('1')
        ->and(catalogTableIndexColumns('seats'))
        ->toContain(['studio_id', 'row_label', 'number'])
        ->toContain(['studio_id', 'grid_row', 'grid_col'])
        ->toContain(['id', 'studio_id']);

    $pricingColumns = catalogTableColumns('pricing_rules');
    expect($pricingColumns)->toHaveKeys([
        'id',
        'cinema_id',
        'studio_type',
        'day_type',
        'price',
        'created_at',
        'updated_at',
    ])
        ->and($pricingColumns['price']->COLUMN_TYPE)->toBe('bigint unsigned')
        ->and(catalogTableIndexColumns('pricing_rules'))
        ->toContain(['cinema_id', 'studio_type', 'day_type']);

    $now = now();
    $cinemaId = DB::table('cinemas')->insertGetId([
        'slug' => 'studio-cinema',
        'name' => 'Studio Cinema',
        'city' => 'Cikarang',
        'address' => 'Jl. Studio',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    expect(fn (): int => DB::table('studios')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'cinema_id' => $cinemaId,
        'name' => 'Studio Invalid Type',
        'type' => 'imax',
        'grid_rows' => 5,
        'grid_cols' => 5,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    expect(fn (): int => DB::table('studios')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'cinema_id' => $cinemaId,
        'name' => 'Studio Zero Grid',
        'type' => 'regular',
        'grid_rows' => 0,
        'grid_cols' => 5,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    $studioId = DB::table('studios')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'cinema_id' => $cinemaId,
        'name' => 'Studio 1',
        'type' => 'regular',
        'grid_rows' => 8,
        'grid_cols' => 12,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    expect(fn (): int => DB::table('studios')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'cinema_id' => $cinemaId,
        'name' => 'Studio 1',
        'type' => 'premier',
        'grid_rows' => 6,
        'grid_cols' => 8,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    expect(fn (): int => DB::table('seats')->insertGetId([
        'studio_id' => $studioId,
        'row_label' => 'A',
        'number' => 0,
        'grid_row' => 1,
        'grid_col' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    DB::table('seats')->insert([
        'studio_id' => $studioId,
        'row_label' => 'A',
        'number' => 1,
        'grid_row' => 1,
        'grid_col' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    expect(fn (): bool => DB::table('seats')->insert([
        'studio_id' => $studioId,
        'row_label' => 'A',
        'number' => 1,
        'grid_row' => 1,
        'grid_col' => 2,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    expect(fn (): bool => DB::table('seats')->insert([
        'studio_id' => $studioId,
        'row_label' => 'A',
        'number' => 2,
        'grid_row' => 1,
        'grid_col' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    expect(fn (): bool => DB::table('pricing_rules')->insert([
        'cinema_id' => $cinemaId,
        'studio_type' => 'regular',
        'day_type' => 'holiday',
        'price' => 45000,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    expect(fn (): bool => DB::table('pricing_rules')->insert([
        'cinema_id' => $cinemaId,
        'studio_type' => 'regular',
        'day_type' => 'weekday',
        'price' => 0,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    DB::table('pricing_rules')->insert([
        'cinema_id' => $cinemaId,
        'studio_type' => 'regular',
        'day_type' => 'weekday',
        'price' => 45000,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    expect(fn (): bool => DB::table('pricing_rules')->insert([
        'cinema_id' => $cinemaId,
        'studio_type' => 'regular',
        'day_type' => 'weekday',
        'price' => 50000,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    expect(fn (): int => DB::table('cinemas')->where('id', $cinemaId)->delete())
        ->toThrow(QueryException::class);

    DB::table('studios')->where('id', $studioId)->delete();
    expect(DB::table('seats')->where('studio_id', $studioId)->exists())->toBeFalse();

    DB::table('cinemas')->where('id', $cinemaId)->delete();
    expect(DB::table('pricing_rules')->where('cinema_id', $cinemaId)->exists())->toBeFalse();
});

it('creates films, genres, film_genre, and showtimes with composite fk, checks, and indexes', function (): void {
    $filmColumns = catalogTableColumns('films');
    expect($filmColumns)->toHaveKeys([
        'id',
        'slug',
        'title',
        'synopsis',
        'duration_minutes',
        'age_rating',
        'release_date',
        'poster_path',
        'trailer_url',
        'deleted_at',
        'created_at',
        'updated_at',
    ])
        ->and($filmColumns['release_date']->COLUMN_TYPE)->toBe('date')
        ->and($filmColumns['deleted_at']->COLUMN_TYPE)->toBe('datetime')
        ->and(catalogTableIndexColumns('films'))
        ->toContain(['slug'])
        ->toContain(['title'])
        ->toContain(['release_date']);

    $genreColumns = catalogTableColumns('genres');
    expect($genreColumns)->toHaveKeys(['id', 'slug', 'name', 'created_at', 'updated_at'])
        ->and(catalogTableIndexColumns('genres'))
        ->toContain(['slug'])
        ->toContain(['name']);

    expect(catalogTableColumns('film_genre'))->toHaveKeys(['film_id', 'genre_id'])
        ->and(catalogTableIndexColumns('film_genre'))
        ->toContain(['film_id', 'genre_id'])
        ->toContain(['genre_id', 'film_id']);

    $showtimeColumns = catalogTableColumns('showtimes');
    expect($showtimeColumns)->toHaveKeys([
        'id',
        'ulid',
        'cinema_id',
        'studio_id',
        'film_id',
        'starts_at',
        'ends_at',
        'price_per_seat',
        'deleted_at',
        'created_at',
        'updated_at',
    ])
        ->and($showtimeColumns['ulid']->COLUMN_TYPE)->toBe('char(26)')
        ->and($showtimeColumns['starts_at']->COLUMN_TYPE)->toBe('datetime')
        ->and($showtimeColumns['ends_at']->COLUMN_TYPE)->toBe('datetime')
        ->and($showtimeColumns['price_per_seat']->COLUMN_TYPE)->toBe('bigint unsigned')
        ->and($showtimeColumns['deleted_at']->COLUMN_TYPE)->toBe('datetime')
        ->and(catalogTableIndexColumns('showtimes'))
        ->toContain(['ulid'])
        ->toContain(['id', 'cinema_id'])
        ->toContain(['id', 'studio_id'])
        ->toContain(['cinema_id', 'starts_at'])
        ->toContain(['film_id', 'starts_at'])
        ->toContain(['studio_id', 'starts_at', 'ends_at']);

    $now = now();
    $cinemaOneId = DB::table('cinemas')->insertGetId([
        'slug' => 'cinema-one',
        'name' => 'Cinema One',
        'city' => 'Cikarang',
        'address' => 'Jl. One',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $cinemaTwoId = DB::table('cinemas')->insertGetId([
        'slug' => 'cinema-two',
        'name' => 'Cinema Two',
        'city' => 'Cikarang',
        'address' => 'Jl. Two',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $studioOneId = DB::table('studios')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'cinema_id' => $cinemaOneId,
        'name' => 'Studio 1',
        'type' => 'regular',
        'grid_rows' => 8,
        'grid_cols' => 12,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    expect(fn (): int => DB::table('films')->insertGetId([
        'slug' => 'invalid-rating-film',
        'title' => 'Invalid Rating',
        'synopsis' => 'Synopsis',
        'duration_minutes' => 100,
        'age_rating' => '18+',
        'release_date' => '2026-12-01',
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    expect(fn (): int => DB::table('films')->insertGetId([
        'slug' => 'zero-duration-film',
        'title' => 'Zero Duration',
        'synopsis' => 'Synopsis',
        'duration_minutes' => 0,
        'age_rating' => 'SU',
        'release_date' => '2026-12-01',
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    $filmId = DB::table('films')->insertGetId([
        'slug' => 'pasukan-cahaya',
        'title' => 'Pasukan Cahaya',
        'synopsis' => 'Film aksi fiksi ilmiah fiktif.',
        'duration_minutes' => 142,
        'age_rating' => '13+',
        'release_date' => '2026-12-01',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $genreId = DB::table('genres')->insertGetId([
        'slug' => 'aksi',
        'name' => 'Aksi',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('film_genre')->insert([
        'film_id' => $filmId,
        'genre_id' => $genreId,
    ]);

    expect(fn (): int => DB::table('showtimes')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'cinema_id' => $cinemaTwoId,
        'studio_id' => $studioOneId,
        'film_id' => $filmId,
        'starts_at' => '2026-12-13 10:00:00',
        'ends_at' => '2026-12-13 12:22:00',
        'price_per_seat' => 45000,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    expect(fn (): int => DB::table('showtimes')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'cinema_id' => $cinemaOneId,
        'studio_id' => $studioOneId,
        'film_id' => $filmId,
        'starts_at' => '2026-12-13 12:00:00',
        'ends_at' => '2026-12-13 12:00:00',
        'price_per_seat' => 45000,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    expect(fn (): int => DB::table('showtimes')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'cinema_id' => $cinemaOneId,
        'studio_id' => $studioOneId,
        'film_id' => $filmId,
        'starts_at' => '2026-12-13 10:00:00',
        'ends_at' => '2026-12-13 12:22:00',
        'price_per_seat' => 0,
        'created_at' => $now,
        'updated_at' => $now,
    ]))->toThrow(QueryException::class);

    $showtimeId = DB::table('showtimes')->insertGetId([
        'ulid' => strtolower((string) Str::ulid()),
        'cinema_id' => $cinemaOneId,
        'studio_id' => $studioOneId,
        'film_id' => $filmId,
        'starts_at' => '2026-12-13 10:00:00',
        'ends_at' => '2026-12-13 12:22:00',
        'price_per_seat' => 45000,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    expect($showtimeId)->toBeGreaterThan(0);

    expect(fn (): int => DB::table('films')->where('id', $filmId)->delete())
        ->toThrow(QueryException::class);
    expect(fn (): int => DB::table('studios')->where('id', $studioOneId)->delete())
        ->toThrow(QueryException::class);

    DB::table('genres')->where('id', $genreId)->delete();
    expect(DB::table('film_genre')->where('film_id', $filmId)->exists())->toBeFalse();
});
