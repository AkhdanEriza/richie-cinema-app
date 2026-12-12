<?php

declare(strict_types=1);

use App\Enums\AgeRating;
use App\Enums\StudioType;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\Genre;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Support\RateLimitCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Cache::flush();
});

function createFailingCatalogCacheStore(): Store
{
    return new class implements Store
    {
        public function get($key): never
        {
            throw new RedisException('Connection refused');
        }

        public function many(array $keys): never
        {
            throw new RedisException('Connection refused');
        }

        public function put($key, $value, $seconds): never
        {
            throw new RedisException('Connection refused');
        }

        public function putMany(array $values, $seconds): never
        {
            throw new RedisException('Connection refused');
        }

        public function increment($key, $value = 1): never
        {
            throw new RedisException('Connection refused');
        }

        public function decrement($key, $value = 1): never
        {
            throw new RedisException('Connection refused');
        }

        public function forever($key, $value): never
        {
            throw new RedisException('Connection refused');
        }

        public function touch($key, $seconds): never
        {
            throw new RedisException('Connection refused');
        }

        public function forget($key): never
        {
            throw new RedisException('Connection refused');
        }

        public function flush(): never
        {
            throw new RedisException('Connection refused');
        }

        public function getPrefix(): string
        {
            return 'richie_test_';
        }
    };
}

/**
 * @param  array<mixed>  $data
 * @return list<string>
 */
function collectForbiddenKeysRecursively(array $data, array $forbiddenKeys, string $prefix = ''): array
{
    $found = [];

    foreach ($data as $key => $value) {
        $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";

        if (is_string($key) && in_array($key, $forbiddenKeys, true)) {
            $found[] = $path;
        }

        if (is_array($value)) {
            $found = [...$found, ...collectForbiddenKeysRecursively($value, $forbiddenKeys, $path)];
        }
    }

    return $found;
}

it('shows now_showing, coming_soon, and active cinemas separately on home for guests and excludes past films without showtimes', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));

    $cinema = Cinema::factory()->create(['name' => 'AEON Mall Deltamas XXI']);
    $studio = Studio::factory()->for($cinema)->create();
    $genre = Genre::query()->create(['slug' => 'drama', 'name' => 'Drama']);

    $nowFilm = Film::factory()->nowShowing()->create(['slug' => 'film-tayang', 'title' => 'Film Tayang']);
    $nowFilm->genres()->attach($genre);
    Showtime::factory()->for($cinema)->for($studio)->for($nowFilm)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-13 14:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-13 16:00:00', 'Asia/Jakarta')->utc(),
    ]);

    $soonFilm = Film::factory()->comingSoon()->create(['slug' => 'film-mendatang', 'title' => 'Film Mendatang']);
    $soonFilm->genres()->attach($genre);

    $pastUnscheduledFilm = Film::factory()->create([
        'slug' => 'film-lama',
        'title' => 'Film Lama',
        'release_date' => '2026-11-01',
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/home')
            ->has('now_showing', 1, fn (Assert $item) => $item
                ->where('slug', 'film-tayang')
                ->where('status', 'now_showing')
                ->etc()
            )
            ->has('coming_soon', 1, fn (Assert $item) => $item
                ->where('slug', 'film-mendatang')
                ->where('status', 'coming_soon')
                ->etc()
            )
            ->has('cinemas', 1, fn (Assert $item) => $item
                ->where('slug', $cinema->slug)
                ->etc()
            )
            ->where('now_showing', fn ($items): bool => ! collect($items)->pluck('slug')->contains($pastUnscheduledFilm->slug))
            ->where('coming_soon', fn ($items): bool => ! collect($items)->pluck('slug')->contains($pastUnscheduledFilm->slug))
        );
})->group('T-CT-01', 'T-CT-02', 'T-CT-03');

it('filters showtimes by cinema and studio_type on film detail', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));

    $cinemaA = Cinema::factory()->create(['slug' => 'aeon-deltamas-xxi', 'name' => 'AEON Mall Deltamas XXI']);
    $cinemaB = Cinema::factory()->create(['slug' => 'cgv-jababeka', 'name' => 'CGV Jababeka']);
    $studioPremier = Studio::factory()->for($cinemaA)->create(['name' => 'Studio Premier', 'type' => StudioType::Premier]);
    $studioRegular = Studio::factory()->for($cinemaA)->create(['name' => 'Studio Reguler', 'type' => StudioType::Regular]);
    $studioOther = Studio::factory()->for($cinemaB)->create(['name' => 'Studio 1', 'type' => StudioType::Premier]);

    $film = Film::factory()->nowShowing()->create(['slug' => 'detak-terakhir']);

    $matching = Showtime::factory()->for($cinemaA)->for($studioPremier)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-13 15:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-13 17:00:00', 'Asia/Jakarta')->utc(),
    ]);
    Showtime::factory()->for($cinemaA)->for($studioRegular)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-13 16:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-13 18:00:00', 'Asia/Jakarta')->utc(),
    ]);
    Showtime::factory()->for($cinemaB)->for($studioOther)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-13 17:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-13 19:00:00', 'Asia/Jakarta')->utc(),
    ]);

    $this->get(route('films.show', [
        'film' => $film->slug,
        'date' => '2026-12-13',
        'cinema' => $cinemaA->slug,
        'studio_type' => StudioType::Premier->value,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/films/show')
            ->has('showtimes', 1)
            ->where('showtimes.0.ulid', $matching->ulid)
            ->where('filters.cinema', $cinemaA->slug)
            ->where('filters.studio_type', StudioType::Premier->value)
        );

    Showtime::factory()->for($cinemaA)->for($studioPremier)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-15 17:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-15 19:00:00', 'Asia/Jakarta')->utc(),
    ]);
    Showtime::factory()->for($cinemaB)->for($studioOther)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-16 17:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-16 19:00:00', 'Asia/Jakarta')->utc(),
    ]);

    // When filtering by cinema B on 2026-12-14, nearest_date must skip 2026-12-15 (cinema A only)
    // and suggest 2026-12-16 (cinema B).
    $this->get(route('films.show', [
        'film' => $film->slug,
        'date' => '2026-12-14',
        'cinema' => $cinemaB->slug,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('showtimes', 0)
            ->where('dates', ['2026-12-13', '2026-12-16'])
            ->where('filters.nearest_date', '2026-12-16')
        );
})->group('T-CT-04');

it('marks showtimes starting within 10 minutes as not bookable and excludes past or soft-deleted showtimes and films', function (): void {
    $nowWib = CarbonImmutable::parse('2026-12-13 13:00:00', 'Asia/Jakarta');
    $this->travelTo($nowWib);

    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create();
    $film = Film::factory()->nowShowing()->create(['slug' => 'pasukan-cahaya']);

    $closingShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $nowWib->addMinutes(9)->utc(),
        'ends_at' => $nowWib->addMinutes(129)->utc(),
    ]);
    $openShowtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $nowWib->addMinutes(11)->utc(),
        'ends_at' => $nowWib->addMinutes(131)->utc(),
    ]);
    Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $nowWib->subMinutes(5)->utc(),
        'ends_at' => $nowWib->addMinutes(115)->utc(),
    ]);
    Showtime::factory()->for($cinema)->for($studio)->for($film)->trashed()->create([
        'starts_at' => $nowWib->addHours(3)->utc(),
        'ends_at' => $nowWib->addHours(5)->utc(),
    ]);

    $this->get(route('films.show', ['film' => $film->slug, 'date' => '2026-12-13']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('showtimes', 2)
            ->where('showtimes.0.ulid', $closingShowtime->ulid)
            ->where('showtimes.0.is_bookable', false)
            ->where('showtimes.1.ulid', $openShowtime->ulid)
            ->where('showtimes.1.is_bookable', true)
        );

    $film->delete();
    $this->get(route('films.show', ['film' => $film->slug]))->assertNotFound();
})->group('T-CT-05', 'T-CT-06');

it('hides disabled cinemas from cinema index and film schedules and returns 404 on disabled cinema detail', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));

    $enabledCinema = Cinema::factory()->create(['slug' => 'bioskop-aktif']);
    $disabledCinema = Cinema::factory()->disabled()->create(['slug' => 'bioskop-nonaktif']);
    $enabledStudio = Studio::factory()->for($enabledCinema)->create();
    $disabledStudio = Studio::factory()->for($disabledCinema)->create();

    $film = Film::factory()->nowShowing()->create(['slug' => 'kota-di-bawah-hujan']);

    $activeShowtime = Showtime::factory()->for($enabledCinema)->for($enabledStudio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-13 15:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-13 17:00:00', 'Asia/Jakarta')->utc(),
    ]);
    Showtime::factory()->for($disabledCinema)->for($disabledStudio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-13 18:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-13 20:00:00', 'Asia/Jakarta')->utc(),
    ]);

    $this->get(route('cinemas.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/cinemas/index')
            ->has('cinemas', 1)
            ->where('cinemas.0.slug', 'bioskop-aktif')
        );

    $this->get(route('films.show', ['film' => $film->slug, 'date' => '2026-12-13']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('showtimes', 1)
            ->where('showtimes.0.ulid', $activeShowtime->ulid)
        );

    $this->get(route('cinemas.show', ['cinema' => $disabledCinema->slug]))->assertNotFound();
})->group('T-CT-07');

it('falls back to default query parameters without errors when date, sort, status, or filters are invalid or out of range', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));

    $cinema = Cinema::factory()->create(['slug' => 'aeon-deltamas-xxi']);
    $studio = Studio::factory()->for($cinema)->create();
    $film = Film::factory()->nowShowing()->create(['slug' => 'gerbang-nusantara']);
    Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-13 15:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-13 17:00:00', 'Asia/Jakarta')->utc(),
    ]);

    $this->get(route('films.index', [
        'q' => 'a',
        'genre' => 'tidak-ada',
        'status' => 'invalid',
        'sort' => 'id;DROP TABLE films',
        'page' => -5,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.q', null)
            ->where('filters.genre', null)
            ->where('filters.status', null)
            ->where('filters.sort', 'release_date')
        );

    foreach (['2026-12-12', '2027-02-01', 'not-a-date', '2026-02-30'] as $invalidDate) {
        $this->get(route('films.show', [
            'film' => $film->slug,
            'date' => $invalidDate,
            'cinema' => 'bioskop-palsu',
            'studio_type' => 'imax',
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.date', '2026-12-13')
                ->where('filters.cinema', null)
                ->where('filters.studio_type', null)
            );

        $this->get(route('cinemas.show', [
            'cinema' => $cinema->slug,
            'date' => $invalidDate,
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.date', '2026-12-13')
            );
    }
})->group('T-CT-08', 'T-VL-08', 'T-VL-21');

it('escapes SQL LIKE wildcards % and _ in film search query', function (): void {
    Film::factory()->create(['slug' => 'film-persen', 'title' => 'Misi 100% Berhasil']);
    Film::factory()->create(['slug' => 'film-biasa', 'title' => 'Misi Rahasia']);
    Film::factory()->create(['slug' => 'film-underscore', 'title' => 'Kode_Rahasia']);

    $this->get(route('films.index', ['q' => '100%']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('films.data', 1)
            ->where('films.data.0.slug', 'film-persen')
        );

    $this->get(route('films.index', ['q' => 'Kode_']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('films.data', 1)
            ->where('films.data.0.slug', 'film-underscore')
        );
})->group('T-CT-09');

it('groups and outputs UTC showtimes accurately across WIB midnight boundary', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));

    $cinema = Cinema::factory()->create(['slug' => 'cinepolis-lippo']);
    $studio = Studio::factory()->for($cinema)->create();
    $film = Film::factory()->nowShowing()->create(['slug' => 'malam-panjang']);

    // 2026-12-13 17:30:00 UTC === 2026-12-14 00:30:00 WIB (next WIB calendar day)
    $utcBoundaryStartsAt = CarbonImmutable::parse('2026-12-13 17:30:00', 'UTC');
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $utcBoundaryStartsAt,
        'ends_at' => $utcBoundaryStartsAt->addHours(2),
    ]);

    $this->get(route('films.show', ['film' => $film->slug, 'date' => '2026-12-14']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dates', ['2026-12-14'])
            ->has('showtimes', 1)
            ->where('showtimes.0.ulid', $showtime->ulid)
            ->where('showtimes.0.starts_at', $utcBoundaryStartsAt->toIso8601String())
        );

    $this->get(route('cinemas.show', ['cinema' => $cinema->slug, 'date' => '2026-12-14']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dates', ['2026-12-14'])
            ->has('films', 1)
            ->where('films.0.showtimes.0.ulid', $showtime->ulid)
        );
})->group('T-CT-10');

it('keeps cold query counts constant and within budget for 3 and 30 rows across catalog pages', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 08:00:00', 'Asia/Jakarta'));

    $seedCatalogData = function (int $filmCount): array {
        $cinema = Cinema::factory()->create();
        $studio = Studio::factory()->for($cinema)->create(['grid_rows' => 2, 'grid_cols' => 5]);
        $genre = Genre::query()->firstOrCreate(['slug' => 'aksi'], ['name' => 'Aksi']);
        $targetFilm = null;

        for ($i = 0; $i < $filmCount; $i++) {
            $film = Film::factory()->nowShowing()->create();
            $film->genres()->attach($genre);
            if ($targetFilm === null) {
                $targetFilm = $film;
            }

            $startsAt = CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta')->addMinutes($i * 20)->utc();
            Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addMinutes(120),
            ]);

            if ($i < $filmCount && $targetFilm->id !== $film->id) {
                $extraStart = CarbonImmutable::parse('2026-12-13 12:00:00', 'Asia/Jakarta')->addMinutes($i * 25)->utc();
                Showtime::factory()->for($cinema)->for($studio)->for($targetFilm)->create([
                    'starts_at' => $extraStart,
                    'ends_at' => $extraStart->addMinutes(120),
                ]);
            }
        }

        return [$cinema, $targetFilm];
    };

    $measureQueries = function (string $url): int {
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    [$smallCinema, $smallFilm] = $seedCatalogData(3);
    assert($smallCinema instanceof Cinema && $smallFilm instanceof Film);

    $smallHomeQueries = $measureQueries(route('home'));
    $smallFilmsIndexQueries = $measureQueries(route('films.index'));
    $smallFilmShowQueries = $measureQueries(route('films.show', ['film' => $smallFilm->slug, 'date' => '2026-12-13']));
    $smallCinemaShowQueries = $measureQueries(route('cinemas.show', ['cinema' => $smallCinema->slug, 'date' => '2026-12-13']));

    [$largeCinema, $largeFilm] = $seedCatalogData(30);
    assert($largeCinema instanceof Cinema && $largeFilm instanceof Film);

    $largeHomeQueries = $measureQueries(route('home'));
    $largeFilmsIndexQueries = $measureQueries(route('films.index'));
    $largeFilmShowQueries = $measureQueries(route('films.show', ['film' => $largeFilm->slug, 'date' => '2026-12-13']));
    $largeCinemaShowQueries = $measureQueries(route('cinemas.show', ['cinema' => $largeCinema->slug, 'date' => '2026-12-13']));

    expect($smallHomeQueries)->toBeLessThanOrEqual(6)->toBe($largeHomeQueries)
        ->and($smallFilmsIndexQueries)->toBeLessThanOrEqual(5)->toBe($largeFilmsIndexQueries)
        ->and($smallFilmShowQueries)->toBeLessThanOrEqual(8)->toBe($largeFilmShowQueries)
        ->and($smallCinemaShowQueries)->toBeLessThanOrEqual(8)->toBe($largeCinemaShowQueries);
})->group('T-CT-11');

it('invalidates cached film and cinema schedules when data changes and recomputes live seat availability', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));

    $cinema = Cinema::factory()->create(['slug' => 'aeon-deltamas-xxi']);
    $studio = Studio::factory()->for($cinema)->create(['grid_rows' => 1, 'grid_cols' => 4]);
    $seat1 = new Seat([
        'studio_id' => $studio->id,
        'row_label' => 'A',
        'number' => 1,
        'grid_row' => 1,
        'grid_col' => 1,
    ]);
    $seat1->is_enabled = true;
    $seat1->save();

    $seat2 = new Seat([
        'studio_id' => $studio->id,
        'row_label' => 'A',
        'number' => 2,
        'grid_row' => 1,
        'grid_col' => 2,
    ]);
    $seat2->is_enabled = true;
    $seat2->save();

    $film = Film::factory()->nowShowing()->create([
        'slug' => 'surat-dari-bulan',
        'title' => 'Surat dari Bulan',
    ]);

    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-13 15:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-13 17:00:00', 'Asia/Jakarta')->utc(),
        'price_per_seat' => 45000,
    ]);

    // Warm caches
    $this->get(route('films.show', ['film' => $film->slug, 'date' => '2026-12-13']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('film.title', 'Surat dari Bulan')
            ->where('showtimes.0.available_seats', 2)
        );

    $this->get(route('cinemas.show', ['cinema' => $cinema->slug, 'date' => '2026-12-13']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('films.0.showtimes.0.price_per_seat', 45000)
            ->where('films.0.showtimes.0.available_seats', 2)
        );

    // Live seat claim must bypass cache immediately
    $user = User::factory()->create();
    $booking = Booking::factory()->for($user)->for($showtime)->create([
        'cinema_id' => $cinema->id,
        'seat_count' => 1,
        'unit_price' => 45000,
        'total_amount' => 45000,
    ]);
    BookingSeat::query()->create([
        'booking_id' => $booking->id,
        'showtime_id' => $showtime->id,
        'studio_id' => $studio->id,
        'seat_id' => $seat1->id,
        'expires_at' => now()->addMinutes(10),
    ]);

    $this->get(route('cinemas.show', ['cinema' => $cinema->slug, 'date' => '2026-12-13']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('films.0.showtimes.0.available_seats', 1)
        );

    // Mutate film and showtime -> observer invalidates caches
    $film->update(['title' => 'Surat dari Bulan Edisi Baru']);
    $showtime->update(['price_per_seat' => 55000]);

    $this->get(route('films.show', ['film' => $film->slug, 'date' => '2026-12-13']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('film.title', 'Surat dari Bulan Edisi Baru')
            ->where('showtimes.0.price_per_seat', 55000)
            ->where('showtimes.0.available_seats', 1)
        );

    $this->get(route('cinemas.show', ['cinema' => $cinema->slug, 'date' => '2026-12-13']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('films.0.film.title', 'Surat dari Bulan Edisi Baru')
            ->where('films.0.showtimes.0.price_per_seat', 55000)
        );
})->group('T-CT-12');

it('serves all public catalog pages with status 200 and warning logs when Redis is unavailable', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));

    $cinema = Cinema::factory()->create(['slug' => 'aeon-deltamas-xxi']);
    $studio = Studio::factory()->for($cinema)->create();
    $film = Film::factory()->nowShowing()->create(['slug' => 'lagu-untuk-fajar']);
    Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-13 15:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-13 17:00:00', 'Asia/Jakarta')->utc(),
    ]);

    /** @var list<array{level: string, message: string, context: array<string, mixed>}> $logs */
    $logs = [];
    Log::listen(function (MessageLogged $event) use (&$logs): void {
        $logs[] = [
            'level' => $event->level,
            'message' => $event->message,
            'context' => $event->context,
        ];
    });

    $failingStore = createFailingCatalogCacheStore();
    $failingLimiter = new CacheRateLimiter(new Repository($failingStore));
    $this->app->instance(CacheRateLimiter::class, $failingLimiter);
    RateLimiter::swap($failingLimiter);
    RateLimitCatalog::register($this->app);
    Cache::extend('failing_catalog', fn (): Repository => new Repository($failingStore));
    config()->set('cache.stores.failing_catalog', ['driver' => 'failing_catalog']);
    config()->set('cache.default', 'failing_catalog');

    $this->get(route('home'))->assertOk();
    $this->get(route('films.index'))->assertOk();
    $this->get(route('films.show', ['film' => $film->slug]))->assertOk();
    $this->get(route('cinemas.index'))->assertOk();
    $this->get(route('cinemas.show', ['cinema' => $cinema->slug]))->assertOk();

    $cacheWarnings = array_values(array_filter(
        $logs,
        static fn (array $entry): bool => $entry['message'] === 'catalog.cache_unavailable' && $entry['level'] === 'warning',
    ));

    expect($cacheWarnings)->not->toBeEmpty();
})->group('T-CT-13');

it('omits internal ids, timestamps, and user data from all public catalog page props and matches frontend contracts', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));

    $genre = Genre::query()->create(['slug' => 'horor', 'name' => 'Horor']);
    $cinema = Cinema::factory()->create(['slug' => 'cgv-living-plaza-jababeka']);
    $studio = Studio::factory()->for($cinema)->create(['type' => StudioType::LargeScreen]);
    $film = Film::factory()->nowShowing()->create([
        'slug' => 'malam-di-rumah-kosong',
        'age_rating' => AgeRating::SeventeenPlus,
        'trailer_url' => 'https://www.youtube.com/watch?v=demo',
    ]);
    $film->genres()->attach($genre);
    Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => CarbonImmutable::parse('2026-12-13 16:00:00', 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-13 18:00:00', 'Asia/Jakarta')->utc(),
    ]);

    $forbiddenKeys = [
        'id',
        'cinema_id',
        'studio_id',
        'film_id',
        'user_id',
        'created_at',
        'updated_at',
        'deleted_at',
        'email',
        'password',
        'is_enabled',
    ];

    $routes = [
        route('home'),
        route('films.index'),
        route('films.show', ['film' => $film->slug]),
        route('cinemas.index'),
        route('cinemas.show', ['cinema' => $cinema->slug]),
    ];

    foreach ($routes as $url) {
        $response = $this->get($url)->assertOk();
        /** @var array{props?: array<string, mixed>} $pageData */
        $pageData = $response->viewData('page');
        $props = $pageData['props'] ?? [];

        expect(collectForbiddenKeysRecursively($props, $forbiddenKeys))
            ->toBeEmpty("Forbidden key leaked in Inertia props for [{$url}].");
    }

    $this->get(route('films.show', ['film' => $film->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('film', fn (Assert $item) => $item
                ->hasAll(['slug', 'title', 'poster_url', 'age_rating', 'duration_minutes', 'genres', 'status', 'release_date', 'synopsis', 'trailer_url'])
            )
            ->has('showtimes.0', fn (Assert $item) => $item
                ->hasAll(['ulid', 'starts_at', 'ends_at', 'price_per_seat', 'studio', 'cinema', 'is_bookable', 'available_seats', 'is_almost_full'])
            )
            ->hasAll(['dates', 'cinemas', 'filters', 'server_now'])
        );
})->group('T-CT-14', 'T-FE-15');
