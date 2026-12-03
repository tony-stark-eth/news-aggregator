<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enrichment\Coverage;

use App\Enrichment\Coverage\DailyCoverageBudget;
use App\Shared\Service\SettingsServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(DailyCoverageBudget::class)]
final class DailyCoverageBudgetTest extends TestCase
{
    private ArrayAdapter $cache;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->cache = new ArrayAdapter();
        $this->clock = new MockClock('2026-12-03 08:00:00');
    }

    public function testTheWholeLimitIsLeftAtTheStartOfADay(): void
    {
        self::assertSame(40, $this->budget(40)->remaining());
    }

    public function testQueuedJobsCountUntilTheLimitIsReached(): void
    {
        $budget = $this->budget(5);

        $budget->spend(2);
        $budget->spend(1);

        self::assertSame(2, $budget->remaining());

        $budget->spend(4);

        self::assertSame(0, $budget->remaining());
    }

    public function testTheCountIsKeptForTheDayAcrossProcesses(): void
    {
        $this->budget(5)->spend(3);

        self::assertSame(2, $this->budget(5)->remaining());
        self::assertSame(3, $this->cache->getItem('coverage_budget_20261203')->get());
    }

    public function testANewDayStartsAgain(): void
    {
        $budget = $this->budget(5);
        $budget->spend(5);

        $this->clock->modify('2026-12-04 00:00:00');

        self::assertSame(5, $budget->remaining());
    }

    public function testTheCountExpiresAfterTwoDays(): void
    {
        $item = $this->createMock(CacheItemInterface::class);
        $item->method('isHit')->willReturn(true);
        $item->method('get')->willReturn(1);
        $item->expects(self::once())->method('set')->with(3);
        $item->expects(self::once())->method('expiresAfter')->with(172_800);
        $cache = $this->createMock(CacheItemPoolInterface::class);
        $cache->expects(self::atLeastOnce())->method('getItem')->with('coverage_budget_20261203')->willReturn($item);
        $cache->expects(self::once())->method('save')->with($item);
        $settings = $this->createStub(SettingsServiceInterface::class);

        new DailyCoverageBudget($cache, $this->clock, $settings)->spend(2);
    }

    public function testAStoredValueThatIsNoNumberCountsAsNothing(): void
    {
        $item = $this->cache->getItem('coverage_budget_20261203');
        $item->set('three');
        $this->cache->save($item);

        self::assertSame(5, $this->budget(5)->remaining());
    }

    private function budget(int $limit): DailyCoverageBudget
    {
        $settings = $this->createStub(SettingsServiceInterface::class);
        $settings->method('getCoverageDailyLimit')->willReturn($limit);

        return new DailyCoverageBudget($this->cache, $this->clock, $settings);
    }
}
