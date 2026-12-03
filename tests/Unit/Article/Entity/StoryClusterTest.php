<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Entity;

use App\Article\Entity\StoryCluster;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoryCluster::class)]
final class StoryClusterTest extends TestCase
{
    public function testTheTimeSpanWidensWithEachMember(): void
    {
        $cluster = new StoryCluster(new \DateTimeImmutable('2026-12-03 10:00:00'), new \DateTimeImmutable('2026-12-03 08:00:00'));

        self::assertEquals(new \DateTimeImmutable('2026-12-03 08:00:00'), $cluster->getFirstSeenAt());
        self::assertEquals(new \DateTimeImmutable('2026-12-03 10:00:00'), $cluster->getLastSeenAt());

        $cluster->recordSeen(new \DateTimeImmutable('2026-12-03 09:00:00'));
        self::assertEquals(new \DateTimeImmutable('2026-12-03 08:00:00'), $cluster->getFirstSeenAt());
        self::assertEquals(new \DateTimeImmutable('2026-12-03 10:00:00'), $cluster->getLastSeenAt());

        $cluster->recordSeen(new \DateTimeImmutable('2026-12-03 07:00:00'));
        $cluster->recordSeen(new \DateTimeImmutable('2026-12-03 11:00:00'));
        self::assertEquals(new \DateTimeImmutable('2026-12-03 07:00:00'), $cluster->getFirstSeenAt());
        self::assertEquals(new \DateTimeImmutable('2026-12-03 11:00:00'), $cluster->getLastSeenAt());
    }

    public function testCountsStartAtZeroAndCanBeUpdated(): void
    {
        $cluster = new StoryCluster(new \DateTimeImmutable('2026-12-03 10:00:00'), new \DateTimeImmutable('2026-12-03 10:00:00'));

        self::assertNull($cluster->getId());
        self::assertSame(0, $cluster->getArticleCount());
        self::assertSame(0, $cluster->getSourceCount());
        self::assertNull($cluster->getCoverageText());
        self::assertNull($cluster->getCoverageSourceCount());
        self::assertNull($cluster->getCoverageRequestedAt());

        $cluster->updateCounts(5, 3);
        self::assertSame(5, $cluster->getArticleCount());
        self::assertSame(3, $cluster->getSourceCount());
    }
}
