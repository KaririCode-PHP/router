<?php

declare(strict_types=1);

namespace KaririCode\Router\Integration;

use KaririCode\Router\Contract\RouteCacheStore;
use KaririCode\Router\Exception\CacheWriteFailedException;
use KaririCode\Router\Exception\InvalidCacheKeyException;
use Psr\SimpleCache\CacheInterface;

/**
 * Keeps the compiled route table in any PSR-16 cache (APCu, Redis,
 * Memcached), for hosts where the application cannot write PHP files or
 * OPcache is off. It replaces 4.0's CacheBridge, which stored only a
 * marker and never cached a route (code review BUG-002).
 *
 * Preconditions: install a psr/simple-cache implementation; this class is
 * the only one that needs it. The key must use the characters every PSR-16
 * cache accepts (A-Z, a-z, 0-9, "_", ".", up to 64), checked at
 * construction so a bad key fails at boot. A null TTL keeps the table until
 * clear() or the cache's own eviction.
 *
 * Thread-safety: PSR-16 set() replaces a value as a whole; the cache owns
 * its concurrency.
 *
 * Side effects: save() and clear() write to the cache.
 *
 * Example:
 *
 * ```php
 * // The documentation checkout provides a PSR-16 in-memory cache fixture.
 * $cache = new \KaririCode\Router\Tests\Fixture\InMemorySimpleCache();
 * $store = new \KaririCode\Router\Integration\SimpleCacheStore($cache, 'app.routes');
 * $store->save(['example' => 42]);
 * assert($store->load() === ['example' => 42]);
 * $store->clear();
 * ```
 *
 * References: PSR-16 §1.2 (keys); ADR-003; ADR-009; KaririCode Spec V4.3.3
 * §8.4 (the PSR boundary).
 *
 * @see https://www.php-fig.org/psr/psr-16/
 *
 * @api
 */
final readonly class SimpleCacheStore implements RouteCacheStore
{
    public function __construct(
        private CacheInterface $cache,
        private string $key = 'kariricode.router.table',
        private ?int $ttl = null,
    ) {
        if (preg_match('/\A[A-Za-z0-9_.]{1,64}\z/', $key) !== 1) {
            throw InvalidCacheKeyException::outsidePortableSet($key);
        }
    }

    #[\Override]
    public function load(): ?array
    {
        return self::tableOrNull($this->cache->get($this->key));
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private static function tableOrNull(mixed $data): ?array
    {
        return is_array($data) ? $data : null;
    }

    #[\Override]
    public function save(array $table): void
    {
        if (!$this->cache->set(key: $this->key, value: $table, ttl: $this->ttl)) {
            throw CacheWriteFailedException::toCacheKey($this->key);
        }
    }

    #[\Override]
    public function clear(): void
    {
        if (!$this->cache->delete($this->key)) {
            throw CacheWriteFailedException::toCacheKey($this->key);
        }
    }
}
