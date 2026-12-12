<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Cache\TaggableStore;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Redis\LimiterTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RedisException;
use Throwable;

final class CatalogCache
{
    public const int HOME_TTL_SECONDS = 300;

    public const int FILM_TTL_SECONDS = 300;

    public const int SHOWTIMES_TTL_SECONDS = 120;

    public const int CINEMAS_TTL_SECONDS = 900;

    public const int GENRES_TTL_SECONDS = 900;

    private const string NAMESPACE_VERSION_KEY = 'catalog:namespace_version';

    /**
     * @template T
     *
     * @param  list<string>  $tags
     * @param  Closure(): T  $resolver
     * @return T
     */
    public function remember(array $tags, string $key, int $ttlSeconds, Closure $resolver): mixed
    {
        $store = $this->defaultRepository();
        $isTaggable = $store->getStore() instanceof TaggableStore;
        $repository = $tags !== [] && $isTaggable ? $store->tags($tags) : $store;

        try {
            $resolvedKey = $isTaggable ? $key : $this->namespacedKey($store, $key);
            $cached = $repository->get($resolvedKey);
            if ($cached !== null) {
                /** @var T $cached */
                return $cached;
            }
        } catch (Throwable $exception) {
            if (! $this->isStoreFailure($exception)) {
                throw $exception;
            }

            Log::warning('catalog.cache_unavailable', [
                'operation' => 'read',
                'key' => $key,
                'tags' => $tags,
                'exception' => $exception::class,
            ]);

            return $resolver();
        }

        $value = $resolver();

        try {
            $repository->put($resolvedKey, $value, $ttlSeconds);
        } catch (Throwable $exception) {
            if (! $this->isStoreFailure($exception)) {
                throw $exception;
            }

            Log::warning('catalog.cache_unavailable', [
                'operation' => 'write',
                'key' => $key,
                'tags' => $tags,
                'exception' => $exception::class,
            ]);
        }

        return $value;
    }

    /**
     * @param  list<string>  $tags
     */
    public function invalidateAfterCommit(array $tags): void
    {
        $uniqueTags = array_values(array_unique($tags));
        if ($uniqueTags === []) {
            return;
        }

        DB::afterCommit(function () use ($uniqueTags): void {
            $this->flushTags($uniqueTags);
        });
    }

    /**
     * @param  list<string>  $tags
     */
    public function flushTags(array $tags): void
    {
        $uniqueTags = array_values(array_unique($tags));
        if ($uniqueTags === []) {
            return;
        }

        $store = $this->defaultRepository();

        if (! $store->getStore() instanceof TaggableStore) {
            try {
                if ($store->increment(self::NAMESPACE_VERSION_KEY) === false) {
                    $store->forever(self::NAMESPACE_VERSION_KEY, 2);
                }
            } catch (Throwable $exception) {
                if (! $this->isStoreFailure($exception)) {
                    throw $exception;
                }

                Log::warning('catalog.cache_unavailable', [
                    'operation' => 'flush',
                    'tags' => $uniqueTags,
                    'exception' => $exception::class,
                ]);
            }

            return;
        }

        foreach ($uniqueTags as $tag) {
            try {
                $store->tags([$tag])->flush();
            } catch (Throwable $exception) {
                if (! $this->isStoreFailure($exception)) {
                    throw $exception;
                }

                Log::warning('catalog.cache_unavailable', [
                    'operation' => 'flush',
                    'tags' => [$tag],
                    'exception' => $exception::class,
                ]);
            }
        }
    }

    public function invalidateAll(): void
    {
        $this->invalidateAfterCommit(['catalog']);
    }

    public function invalidateFilm(int $filmId): void
    {
        $this->invalidateAfterCommit(['home', 'showtimes', "film:{$filmId}"]);
    }

    public function invalidateCinema(int $cinemaId): void
    {
        $this->invalidateAfterCommit(['home', 'cinemas', "cinema:{$cinemaId}"]);
    }

    public function invalidateShowtime(int $cinemaId, int $filmId): void
    {
        $this->invalidateAfterCommit(['home', "cinema:{$cinemaId}", "film:{$filmId}"]);
    }

    public function invalidateGenres(): void
    {
        $this->invalidateAfterCommit(['home', 'genres', 'showtimes']);
    }

    private function namespacedKey(Repository $store, string $key): string
    {
        $version = $store->get(self::NAMESPACE_VERSION_KEY);
        $resolvedVersion = is_numeric($version) ? (int) $version : 1;

        return sprintf('catalog:v%d:%s', $resolvedVersion, $key);
    }

    private function defaultRepository(): Repository
    {
        $root = Cache::getFacadeRoot();

        if ($root instanceof CacheRepository) {
            return $root;
        }

        return Cache::store();
    }

    private function isStoreFailure(Throwable $exception): bool
    {
        $current = $exception;

        while ($current !== null) {
            if ($current instanceof RedisException || $current instanceof LimiterTimeoutException) {
                return true;
            }

            $current = $current->getPrevious();
        }

        return false;
    }
}
