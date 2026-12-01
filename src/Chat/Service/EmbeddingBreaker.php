<?php

declare(strict_types=1);

namespace App\Chat\Service;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class EmbeddingBreaker implements EmbeddingBreakerInterface
{
    public const int FAILURE_THRESHOLD = 5;

    public const int PAUSE_SECONDS = 900;

    private const string CACHE_KEY_PREFIX = 'embedding_breaker_';

    private const int STATE_TTL_SECONDS = 3600;

    public function __construct(
        // In PostgreSQL: the backfill in another container checks whether the model is paused
        #[Autowire(service: 'shared_state.cache')]
        private CacheItemPoolInterface $cache,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function isPaused(string $model): bool
    {
        $pausedUntil = $this->load($model)['paused_until'];
        if ($pausedUntil === null || $this->clock->now()->getTimestamp() >= $pausedUntil) {
            return false;
        }

        $this->logger->debug('Embedding skipped: {model} is paused after repeated failures', [
            'model' => $model,
            'paused_until' => $pausedUntil,
        ]);

        return true;
    }

    public function recordFailure(string $model): void
    {
        $failures = $this->load($model)['failures'] + 1;
        if ($failures < self::FAILURE_THRESHOLD) {
            $this->save($model, $failures, null);

            return;
        }

        $this->save($model, 0, $this->clock->now()->getTimestamp() + self::PAUSE_SECONDS);
        $this->logger->warning('Embedding model {model} paused for {minutes} minutes after {failures} consecutive failures', [
            'model' => $model,
            'minutes' => intdiv(self::PAUSE_SECONDS, 60),
            'failures' => $failures,
        ]);
    }

    public function recordSuccess(string $model): void
    {
        $this->cache->deleteItem($this->key($model));
    }

    /**
     * @return array{failures: int, paused_until: ?int}
     */
    private function load(string $model): array
    {
        $item = $this->cache->getItem($this->key($model));
        if (! $item->isHit()) {
            return [
                'failures' => 0,
                'paused_until' => null,
            ];
        }

        /** @var array{failures: int, paused_until: ?int} $state */
        $state = $item->get();

        return $state;
    }

    private function save(string $model, int $failures, ?int $pausedUntil): void
    {
        $item = $this->cache->getItem($this->key($model));
        $item->set([
            'failures' => $failures,
            'paused_until' => $pausedUntil,
        ]);
        // Longer than the pause, the pause itself is decided by the clock
        $item->expiresAfter(self::STATE_TTL_SECONDS);
        $this->cache->save($item);
    }

    private function key(string $model): string
    {
        // Model ids contain PSR-6 reserved characters ("/" and ":"), so hash them
        return self::CACHE_KEY_PREFIX . hash('xxh128', $model);
    }
}
