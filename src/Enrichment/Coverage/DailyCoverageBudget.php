<?php

declare(strict_types=1);

namespace App\Enrichment\Coverage;

use App\Shared\Service\SettingsServiceInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Counts the comparisons queued per day in the PostgreSQL pool shared_state.cache, which survives cache:clear and
 * worker restarts. A count of stories requested today would miss the second request of a story on the same day (a
 * retry after a failure, an update after new sources), so the cap counts jobs, not stories. Only the maintenance
 * schedule queues them, one run at a time, so the read-then-write needs no lock.
 */
final readonly class DailyCoverageBudget implements CoverageBudgetInterface
{
    private const string KEY_PREFIX = 'coverage_budget_';

    /**
     * Long enough to outlive its day in every time zone
     */
    private const int TTL_SECONDS = 172_800;

    public function __construct(
        #[Autowire(service: 'shared_state.cache')]
        private CacheItemPoolInterface $cache,
        private ClockInterface $clock,
        private SettingsServiceInterface $settings,
    ) {
    }

    public function remaining(): int
    {
        return max(0, $this->settings->getCoverageDailyLimit() - $this->spent());
    }

    public function spend(int $count): void
    {
        $spent = $this->spent();
        $item = $this->cache->getItem($this->key());
        $item->set($spent + $count);
        $item->expiresAfter(self::TTL_SECONDS);
        $this->cache->save($item);
    }

    private function spent(): int
    {
        $item = $this->cache->getItem($this->key());
        $spent = $item->get();

        return $item->isHit() && \is_int($spent) ? $spent : 0;
    }

    private function key(): string
    {
        return self::KEY_PREFIX . $this->clock->now()->format('Ymd');
    }
}
