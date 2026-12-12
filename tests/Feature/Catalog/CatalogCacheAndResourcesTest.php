<?php

declare(strict_types=1);

use App\Enums\AgeRating;
use App\Enums\StudioType;
use App\Http\Resources\CinemaResource;
use App\Http\Resources\FilmCardResource;
use App\Http\Resources\FilmDetailResource;
use App\Http\Resources\ShowtimeResource;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\Genre;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Support\CatalogCache;
use App\Support\ShowtimeSeatAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    Cache::flush();
});

it('formats film, cinema, and showtime resources without exposing internal ids or timestamps', function (): void {
    $genre = Genre::query()->create(['slug' => 'drama', 'name' => 'Drama']);
    $film = Film::factory()->create([
        'slug' => 'laskar-senja',
        'title' => 'Laskar Senja',
        'synopsis' => 'Kisah perjalanan panjang.',
        'duration_minutes' => 118,
        'age_rating' => AgeRating::ThirteenPlus,
        'release_date' => '2026-12-01',
        'poster_path' => '/images/posters/bayangan-di-ujung-senja.svg',
        'trailer_url' => 'https://www.youtube.com/watch?v=demo123',
    ]);
    $film->genres()->attach($genre);
    $film->load('genres');

    $cinema = Cinema::factory()->create([
        'slug' => 'aeon-deltamas-xxi',
        'name' => 'AEON Mall Deltamas XXI',
        'city' => 'Cikarang Pusat',
        'address' => 'Jl. Ganesha Boulevard',
        'phone' => '021-5550101',
    ]);
    $studio = Studio::factory()->for($cinema)->create([
        'name' => 'Studio 1',
        'type' => StudioType::Premier,
    ]);
    $studio->setAttribute('seat_count', 48);
    $cinema->setRelation('studios', collect([$studio]));

    $nowUtc = CarbonImmutable::parse('2026-12-13 10:00:00', 'UTC');
    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create([
        'starts_at' => $nowUtc->addMinutes(11),
        'ends_at' => $nowUtc->addMinutes(129),
        'price_per_seat' => 85000,
    ]);
    $showtime->setRelation('cinema', $cinema);
    $showtime->setRelation('studio', $studio);

    $request = Request::create('/');

    $card = (new FilmCardResource($film, 'now_showing'))->toArray($request);
    expect($card)->toBe([
        'slug' => 'laskar-senja',
        'title' => 'Laskar Senja',
        'poster_url' => '/images/posters/bayangan-di-ujung-senja.svg',
        'age_rating' => '13+',
        'duration_minutes' => 118,
        'genres' => [['slug' => 'drama', 'name' => 'Drama']],
        'status' => 'now_showing',
        'release_date' => '2026-12-01',
    ])->not->toHaveKeys(['id', 'created_at', 'updated_at', 'deleted_at']);

    $detail = (new FilmDetailResource($film, 'now_showing'))->toArray($request);
    expect($detail)->toHaveKeys(['slug', 'title', 'poster_url', 'age_rating', 'duration_minutes', 'genres', 'status', 'release_date', 'synopsis', 'trailer_url'])
        ->and($detail['synopsis'])->toBe('Kisah perjalanan panjang.')
        ->and($detail['trailer_url'])->toBe('https://www.youtube.com/watch?v=demo123')
        ->not->toHaveKeys(['id', 'created_at', 'updated_at', 'deleted_at']);

    $cinemaData = (new CinemaResource($cinema))->toArray($request);
    expect($cinemaData)->toBe([
        'slug' => 'aeon-deltamas-xxi',
        'name' => 'AEON Mall Deltamas XXI',
        'city' => 'Cikarang Pusat',
        'address' => 'Jl. Ganesha Boulevard',
        'phone' => '021-5550101',
        'studios' => [['name' => 'Studio 1', 'type' => 'premier', 'seat_count' => 48]],
    ])->not->toHaveKeys(['id', 'ulid', 'is_enabled', 'created_at', 'updated_at']);

    $showtimeData = ShowtimeResource::formatShowtime($showtime, 12, false, $nowUtc);
    expect($showtimeData)->toBe([
        'ulid' => $showtime->ulid,
        'starts_at' => $nowUtc->addMinutes(11)->toIso8601String(),
        'ends_at' => $nowUtc->addMinutes(129)->toIso8601String(),
        'price_per_seat' => 85000,
        'studio' => ['name' => 'Studio 1', 'type' => 'premier'],
        'cinema' => ['slug' => 'aeon-deltamas-xxi', 'name' => 'AEON Mall Deltamas XXI'],
        'is_bookable' => true,
        'available_seats' => 12,
        'is_almost_full' => false,
    ])->not->toHaveKeys(['id', 'cinema_id', 'studio_id', 'film_id', 'created_at', 'updated_at', 'deleted_at']);

    $closedShowtime = ShowtimeResource::formatShowtime($showtime, 12, false, $nowUtc->addMinutes(2));
    expect($closedShowtime['is_bookable'])->toBeFalse();
})->group('T-CT-05', 'T-CT-14');

it('computes live seat availability and almost-full threshold in a single aggregate query', function (): void {
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create(['grid_rows' => 2, 'grid_cols' => 5]);
    $film = Film::factory()->create();
    $user = User::factory()->create();

    $seats = [];
    for ($i = 1; $i <= 10; $i++) {
        $seat = new Seat([
            'studio_id' => $studio->id,
            'row_label' => 'A',
            'number' => $i,
            'grid_row' => 1,
            'grid_col' => $i,
        ]);
        $seat->is_enabled = $i <= 8;
        $seat->save();
        $seats[] = $seat;
    }

    $showtime = Showtime::factory()->for($cinema)->for($studio)->for($film)->create();
    $booking = Booking::factory()->for($user)->for($showtime)->create([
        'cinema_id' => $cinema->id,
        'seat_count' => 7,
        'unit_price' => $showtime->price_per_seat,
        'total_amount' => $showtime->price_per_seat * 7,
    ]);

    for ($i = 0; $i < 7; $i++) {
        BookingSeat::query()->create([
            'booking_id' => $booking->id,
            'showtime_id' => $showtime->id,
            'studio_id' => $studio->id,
            'seat_id' => $seats[$i]->id,
            'expires_at' => now()->addMinutes(10),
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $availability = app(ShowtimeSeatAvailability::class)->forShowtimeIds([$showtime->id]);
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queryCount)->toBe(1)
        ->and($availability[$showtime->id])->toBe([
            'available_seats' => 1,
            'total_seats' => 8,
            'is_almost_full' => true,
        ]);
})->group('T-CT-11');

it('caches catalog entries by tags and invalidates after commit via observers', function (): void {
    $cache = app(CatalogCache::class);
    $cinema = Cinema::factory()->create();
    $studio = Studio::factory()->for($cinema)->create();
    $film = Film::factory()->create();

    $filmCalls = 0;
    $readFilm = static function () use ($cache, $film, &$filmCalls): string {
        return $cache->remember(['catalog', "film:{$film->id}"], "catalog:test-film:{$film->slug}", 300, static function () use (&$filmCalls, $film): string {
            $filmCalls++;

            return $film->title;
        });
    };

    $cinemaCalls = 0;
    $readCinema = static function () use ($cache, $cinema, &$cinemaCalls): string {
        return $cache->remember(['catalog', "cinema:{$cinema->id}"], "catalog:test-cinema:{$cinema->slug}", 300, static function () use (&$cinemaCalls, $cinema): string {
            $cinemaCalls++;

            return $cinema->name;
        });
    };

    expect($readFilm())->toBe($film->title)
        ->and($readFilm())->toBe($film->title)
        ->and($filmCalls)->toBe(1);

    expect($readCinema())->toBe($cinema->name)
        ->and($readCinema())->toBe($cinema->name)
        ->and($cinemaCalls)->toBe(1);

    Showtime::factory()->for($cinema)->for($studio)->for($film)->create();

    $readFilm();
    $readCinema();

    expect($filmCalls)->toBe(2)
        ->and($cinemaCalls)->toBe(2);
})->group('T-CT-12');

it('falls back to resolver and logs warning when Redis cache is unavailable', function (): void {
    /** @var list<array{level: string, message: string, context: array<string, mixed>}> $logs */
    $logs = [];
    Log::listen(function (MessageLogged $event) use (&$logs): void {
        $logs[] = [
            'level' => $event->level,
            'message' => $event->message,
            'context' => $event->context,
        ];
    });

    $failingStore = new class implements Store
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

    Cache::extend('failing_catalog', fn (): Repository => new Repository($failingStore));
    config()->set('cache.stores.failing_catalog', ['driver' => 'failing_catalog']);
    config()->set('cache.default', 'failing_catalog');

    $result = app(CatalogCache::class)->remember(['catalog'], 'catalog:home', 300, static fn (): array => ['status' => 'fallback']);

    expect($result)->toBe(['status' => 'fallback']);

    $warnings = array_values(array_filter(
        $logs,
        static fn (array $entry): bool => $entry['message'] === 'catalog.cache_unavailable' && $entry['level'] === 'warning',
    ));

    expect($warnings)->not->toBeEmpty();
})->group('T-CT-13');

it('isolates catalog invalidation on non-taggable cache stores without flushing unrelated keys', function (): void {
    $nonTaggableStore = new class implements Store
    {
        /** @var array<string, mixed> */
        private array $items = [];

        public function get($key): mixed
        {
            return $this->items[$key] ?? null;
        }

        public function many(array $keys): array
        {
            $result = [];
            foreach ($keys as $key) {
                $result[$key] = $this->items[$key] ?? null;
            }

            return $result;
        }

        public function put($key, $value, $seconds): bool
        {
            $this->items[$key] = $value;

            return true;
        }

        public function putMany(array $values, $seconds): bool
        {
            foreach ($values as $key => $value) {
                $this->items[$key] = $value;
            }

            return true;
        }

        public function increment($key, $value = 1): int|bool
        {
            if (! isset($this->items[$key])) {
                return false;
            }

            $this->items[$key] = (int) $this->items[$key] + (int) $value;

            return $this->items[$key];
        }

        public function decrement($key, $value = 1): int|bool
        {
            return $this->increment($key, -1 * (int) $value);
        }

        public function forever($key, $value): bool
        {
            $this->items[$key] = $value;

            return true;
        }

        public function touch($key, $seconds): bool
        {
            return isset($this->items[$key]);
        }

        public function forget($key): bool
        {
            unset($this->items[$key]);

            return true;
        }

        public function flush(): bool
        {
            throw new RuntimeException('Full cache flush must not be called for catalog invalidation.');
        }

        public function getPrefix(): string
        {
            return 'richie_test_';
        }
    };

    Cache::extend('non_taggable_catalog', fn (): Repository => new Repository($nonTaggableStore));
    config()->set('cache.stores.non_taggable_catalog', ['driver' => 'non_taggable_catalog']);
    config()->set('cache.default', 'non_taggable_catalog');
    Cache::put('unrelated:session-key', 'keep-me', 300);

    $cache = app(CatalogCache::class);
    $calls = 0;

    $read = static function () use (&$calls, $cache): string {
        return $cache->remember(['catalog', 'home'], 'catalog:home', 300, static function () use (&$calls): string {
            $calls++;

            return 'value-'.$calls;
        });
    };

    expect($read())->toBe('value-1')
        ->and($read())->toBe('value-1')
        ->and($calls)->toBe(1);

    $cache->flushTags(['home']);

    expect($read())->toBe('value-2')
        ->and(Cache::get('unrelated:session-key'))->toBe('keep-me');
})->group('T-CT-12');
