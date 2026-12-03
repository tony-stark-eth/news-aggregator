<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enrichment\Coverage;

use App\Article\Cluster\CoverageCriteria;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Enrichment\Coverage\CoverageBudgetInterface;
use App\Enrichment\Coverage\CoverageDispatcher;
use App\Enrichment\Message\CompareCoverageMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(CoverageDispatcher::class)]
#[UsesClass(CoverageCriteria::class)]
#[UsesClass(CompareCoverageMessage::class)]
final class CoverageDispatcherTest extends TestCase
{
    private const string NOW = '2026-12-03 12:00:00';

    public function testCandidatesAreAskedForWithTheCriteriaOfNow(): void
    {
        $stories = $this->createMock(StoryClusterRepositoryInterface::class);
        $stories->expects(self::once())->method('findCoverageCandidates')->with(
            self::equalTo(CoverageCriteria::at(new \DateTimeImmutable(self::NOW))),
            3,
        )->willReturn([7, 8]);
        $stories->expects(self::never())->method('markCoverageRequested');
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');
        $budget = $this->createMock(CoverageBudgetInterface::class);
        $budget->expects(self::never())->method('spend');

        self::assertSame([7, 8], new CoverageDispatcher($stories, $bus, $budget, new MockClock(self::NOW))->candidates(3));
    }

    public function testTheStoriesAreMarkedAndCountedBeforeTheirJobsAreQueued(): void
    {
        $calls = [];
        $stories = $this->createMock(StoryClusterRepositoryInterface::class);
        $stories->method('findCoverageCandidates')->willReturn([7, 8]);
        $stories->expects(self::once())->method('markCoverageRequested')
            ->with([7, 8], new \DateTimeImmutable(self::NOW))
            ->willReturnCallback(static function () use (&$calls): void {
                $calls[] = 'mark';
            });
        $budget = $this->createMock(CoverageBudgetInterface::class);
        $budget->expects(self::once())->method('spend')->with(2)->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'spend';
        });
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::exactly(2))->method('dispatch')->willReturnCallback(static function (object $message) use (&$calls): Envelope {
            self::assertInstanceOf(CompareCoverageMessage::class, $message);
            $calls[] = 'dispatch ' . $message->clusterId;

            return new Envelope($message);
        });

        $ids = new CoverageDispatcher($stories, $bus, $budget, new MockClock(self::NOW))->dispatch(2);

        self::assertSame([7, 8], $ids);
        self::assertSame(['mark', 'spend', 'dispatch 7', 'dispatch 8'], $calls);
    }

    public function testWithoutCandidatesNothingIsMarkedCountedOrQueued(): void
    {
        $stories = $this->createMock(StoryClusterRepositoryInterface::class);
        $stories->method('findCoverageCandidates')->willReturn([]);
        $stories->expects(self::never())->method('markCoverageRequested');
        $budget = $this->createMock(CoverageBudgetInterface::class);
        $budget->expects(self::never())->method('spend');
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');

        self::assertSame([], new CoverageDispatcher($stories, $bus, $budget, new MockClock(self::NOW))->dispatch(3));
    }
}
