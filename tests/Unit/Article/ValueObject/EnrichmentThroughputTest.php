<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\ValueObject;

use App\Article\ValueObject\EnrichmentThroughput;
use App\Shared\ValueObject\EnrichmentMethod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EnrichmentThroughput::class)]
final class EnrichmentThroughputTest extends TestCase
{
    public function testNoArticlesHaveNoWaitingTime(): void
    {
        $throughput = EnrichmentThroughput::fromTimings(24, []);

        self::assertSame(0, $throughput->total);
        self::assertSame(0, $throughput->ai);
        self::assertNull($throughput->medianWaitSeconds);
        self::assertNull($throughput->p90WaitSeconds);
        self::assertSame(0.0, $throughput->perHour());
    }

    public function testWaitingTimeCountsOnlyAiEnrichedArticles(): void
    {
        $throughput = EnrichmentThroughput::fromTimings(24, [
            $this->timing(0, 3600, EnrichmentMethod::RuleBased),
            $this->timing(0, 120, EnrichmentMethod::Ai),
            $this->timing(0, 0, null),
        ]);

        self::assertSame(3, $throughput->total);
        self::assertSame(1, $throughput->ai);
        self::assertSame(120, $throughput->medianWaitSeconds);
        self::assertSame(120, $throughput->p90WaitSeconds);
    }

    public function testMedianAndNinetiethPercentileUseTheNearestRank(): void
    {
        $timings = [];
        foreach ([10, 1, 9, 2, 8, 3, 7, 4, 6, 5] as $minutes) {
            $timings[] = $this->timing(100, 100 + $minutes * 60, EnrichmentMethod::Ai);
        }

        $throughput = EnrichmentThroughput::fromTimings(24, $timings);

        self::assertSame(300, $throughput->medianWaitSeconds);
        self::assertSame(540, $throughput->p90WaitSeconds);
    }

    public function testPercentilesRoundTheRankUp(): void
    {
        $timings = [];
        foreach ([1, 2, 3, 4, 5, 6] as $minutes) {
            $timings[] = $this->timing(0, $minutes * 60, EnrichmentMethod::Ai);
        }
        $few = EnrichmentThroughput::fromTimings(24, \array_slice($timings, 0, 3));
        $six = EnrichmentThroughput::fromTimings(24, $timings);

        self::assertSame(120, $few->medianWaitSeconds);
        self::assertSame(360, $six->p90WaitSeconds);
    }

    public function testAnEnrichmentBeforeTheFetchCountsAsNoWait(): void
    {
        $throughput = EnrichmentThroughput::fromTimings(24, [$this->timing(500, 400, EnrichmentMethod::Ai)]);

        self::assertSame(0, $throughput->medianWaitSeconds);
    }

    public function testPerHourIsRoundedToOneDecimal(): void
    {
        $timings = array_fill(0, 50, $this->timing(0, 0, EnrichmentMethod::RuleBased));

        self::assertSame(2.1, EnrichmentThroughput::fromTimings(24, $timings)->perHour());
        self::assertSame(24, EnrichmentThroughput::fromTimings(24, $timings)->hours);
    }

    /**
     * @return array{fetchedAt: \DateTimeImmutable, enrichedAt: \DateTimeImmutable, enrichmentMethod: ?EnrichmentMethod}
     */
    private function timing(int $fetched, int $enriched, ?EnrichmentMethod $method): array
    {
        return [
            'fetchedAt' => new \DateTimeImmutable('@' . (1796292000 + $fetched)),
            'enrichedAt' => new \DateTimeImmutable('@' . (1796292000 + $enriched)),
            'enrichmentMethod' => $method,
        ];
    }
}
