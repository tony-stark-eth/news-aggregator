<?php

declare(strict_types=1);

namespace App\Shared\AI\Platform;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class ModelCooldown implements ModelCooldownInterface
{
    private const string CACHE_KEY_PREFIX = 'model_cooldown_';

    public function __construct(
        // In PostgreSQL: the enrichment worker, the chat in the web server and the digests share one rate limit
        #[Autowire(service: 'shared_state.cache')]
        private CacheItemPoolInterface $cache,
        private ClockInterface $clock,
    ) {
    }

    public function isCoolingDown(string $key): bool
    {
        // A miss yields null
        $until = $this->cache->getItem($this->cacheKey($key))->get();

        return is_int($until) && $this->clock->now()->getTimestamp() < $until;
    }

    public function coolDown(string $key, int $seconds): void
    {
        $item = $this->cache->getItem($this->cacheKey($key));
        $item->set($this->clock->now()->getTimestamp() + $seconds);
        // The cooldown itself is decided by the clock; the expiry only cleans up
        $item->expiresAfter($seconds);
        $this->cache->save($item);
    }

    private function cacheKey(string $key): string
    {
        // Model ids contain PSR-6 reserved characters ("/" and ":"), so hash them
        return self::CACHE_KEY_PREFIX . hash('xxh128', $key);
    }
}
