<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\AI\Platform;

use App\Shared\AI\Platform\ModelCooldown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ModelCooldown::class)]
final class ModelCooldownTest extends TestCase
{
    private const string MODEL = 'vendor/model:free';

    public function testAModelWithoutARateLimitIsNotCoolingDown(): void
    {
        $cooldown = new ModelCooldown(new ArrayAdapter(), new MockClock('2026-12-03 10:00:00'));

        self::assertFalse($cooldown->isCoolingDown(self::MODEL));
    }

    public function testCooldownLastsTheGivenSeconds(): void
    {
        $clock = new MockClock('2026-12-03 10:00:00');
        $cooldown = new ModelCooldown(new ArrayAdapter(), $clock);

        $cooldown->coolDown(self::MODEL, 60);

        self::assertTrue($cooldown->isCoolingDown(self::MODEL));
        $clock->sleep(59);
        self::assertTrue($cooldown->isCoolingDown(self::MODEL));
        $clock->sleep(1);
        self::assertFalse($cooldown->isCoolingDown(self::MODEL));
    }

    public function testCooldownIsPerKey(): void
    {
        $cooldown = new ModelCooldown(new ArrayAdapter(), new MockClock('2026-12-03 10:00:00'));

        $cooldown->coolDown(self::MODEL, 60);

        self::assertFalse($cooldown->isCoolingDown('vendor/other:free'));
    }

    public function testTheCacheEntryHoldsTheEndOfTheCooldown(): void
    {
        $cache = new ArrayAdapter();
        $clock = new MockClock('2026-12-03 10:00:00');
        $cooldown = new ModelCooldown($cache, $clock);

        $cooldown->coolDown(self::MODEL, 60);

        self::assertCount(1, $cache->getValues());
        $key = array_key_first($cache->getValues());
        self::assertIsString($key);
        self::assertStringStartsWith('model_cooldown_', $key);
        $values = array_values($cache->getValues());
        self::assertIsString($values[0]);
        self::assertSame($clock->now()->getTimestamp() + 60, unserialize($values[0]));
    }

    public function testTheCacheEntryExpiresWithTheCooldown(): void
    {
        $item = $this->createMock(CacheItemInterface::class);
        $item->method('set')->willReturnSelf();
        $item->expects(self::once())->method('expiresAfter')->with(60)->willReturnSelf();
        $cache = $this->createMock(CacheItemPoolInterface::class);
        $cache->method('getItem')->willReturn($item);
        $cache->expects(self::once())->method('save')->with($item)->willReturn(true);

        new ModelCooldown($cache, new MockClock('2026-12-03 10:00:00'))->coolDown(self::MODEL, 60);
    }
}
