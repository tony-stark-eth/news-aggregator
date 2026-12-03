<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\CoverageCriteria;
use App\Article\Entity\StoryCluster;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CoverageCriteria::class)]
#[CoversClass(StoryCluster::class)]
final class CoverageCriteriaTest extends TestCase
{
    public function testTheWindowsCountBackFromNow(): void
    {
        $criteria = CoverageCriteria::at(new \DateTimeImmutable('2026-12-03 12:00:00+00:00'));

        self::assertEquals(new \DateTimeImmutable('2026-12-02 12:00:00+00:00'), $criteria->seenSince);
        self::assertEquals(new \DateTimeImmutable('2026-12-03 11:30:00+00:00'), $criteria->requestedBefore);
    }

    /**
     * @return iterable<string, array{int, ?int, int, bool}>
     */
    public static function storyProvider(): iterable
    {
        yield 'two sources' => [2, null, 0, false];
        yield 'three sources, no text yet' => [3, null, 0, true];
        yield 'one source more than the text' => [4, 3, 1, false];
        yield 'two sources more than the text' => [5, 3, 1, true];
        yield 'two more, the second text' => [7, 5, 2, true];
        yield 'two more, after three texts' => [9, 7, 3, false];
        yield 'fewer sources than the text' => [3, 5, 1, false];
    }

    #[DataProvider('storyProvider')]
    public function testAStoryNeedsATextWithThreeSourcesAndAgainAfterTwoMoreAtMostThreeTimes(int $sources, ?int $writtenFor, int $runs, bool $needsText): void
    {
        $story = new StoryCluster(new \DateTimeImmutable('2026-12-03 10:00:00'), new \DateTimeImmutable('2026-12-03 11:00:00'));
        for ($run = 0; $run < $runs; ++$run) {
            $story->storeCoverage([
                'overview' => 'Run ' . $run,
            ], (int) $writtenFor);
        }
        $story->updateCounts($sources + 1, $sources);

        self::assertSame($runs, $story->getCoverageRuns());
        self::assertSame($runs === 0 ? null : $writtenFor, $story->getCoverageSourceCount());
        self::assertSame($needsText, CoverageCriteria::needsText($story));
    }

    public function testStoringATextKeepsItWithItsSourceCount(): void
    {
        $story = new StoryCluster(new \DateTimeImmutable('2026-12-03 10:00:00'), new \DateTimeImmutable('2026-12-03 11:00:00'));

        $story->storeCoverage([
            'overview' => 'They agree.',
        ], 4);

        self::assertSame([
            'overview' => 'They agree.',
        ], $story->getCoverageText());
        self::assertSame(4, $story->getCoverageSourceCount());
        self::assertSame(1, $story->getCoverageRuns());
    }
}
