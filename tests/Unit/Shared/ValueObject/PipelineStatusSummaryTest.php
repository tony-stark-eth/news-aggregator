<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\ValueObject;

use App\Shared\ValueObject\PipelineStatusSummary;
use App\Shared\ValueObject\StatusLevel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PipelineStatusSummary::class)]
#[CoversClass(StatusLevel::class)]
final class PipelineStatusSummaryTest extends TestCase
{
    public function testFromCountsAddsPendingFullTextAndEnrichment(): void
    {
        $summary = PipelineStatusSummary::fromCounts(
            [
                'healthy' => 17,
                'degraded' => 1,
                'failing' => 2,
                'disabled_health' => 4,
            ],
            [
                'pending_fulltext' => 3,
                'pending_enrichment' => 9,
                'failed_fulltext' => 236,
            ],
        );

        self::assertSame(17, $summary->healthySources);
        self::assertSame(1, $summary->degradedSources);
        self::assertSame(2, $summary->failingSources);
        self::assertSame(12, $summary->queuedArticles);
        self::assertSame(236, $summary->failedFullText);
        self::assertSame(20, $summary->checkedSources());
    }

    public function testSourcesLevel(): void
    {
        self::assertSame(StatusLevel::Ok, new PipelineStatusSummary(19, 0, 0, 0, 0)->sourcesLevel());
        self::assertSame(StatusLevel::Warn, new PipelineStatusSummary(18, 1, 0, 0, 0)->sourcesLevel());
        self::assertSame(StatusLevel::Fail, new PipelineStatusSummary(17, 1, 1, 0, 0)->sourcesLevel());
    }

    public function testQueueLevel(): void
    {
        self::assertSame(StatusLevel::Ok, new PipelineStatusSummary(1, 0, 0, 0, 0)->queueLevel());
        self::assertSame(StatusLevel::Busy, new PipelineStatusSummary(1, 0, 0, 1, 0)->queueLevel());
    }

    public function testFullTextLevel(): void
    {
        self::assertSame(StatusLevel::Ok, new PipelineStatusSummary(1, 0, 0, 0, 0)->fullTextLevel());
        self::assertSame(StatusLevel::Warn, new PipelineStatusSummary(1, 0, 0, 0, 1)->fullTextLevel());
    }

    /**
     * @return iterable<string, array{PipelineStatusSummary, string}>
     */
    public static function leadChipProvider(): iterable
    {
        yield 'all quiet: sources' => [new PipelineStatusSummary(19, 0, 0, 0, 0), PipelineStatusSummary::CHIP_SOURCES];
        yield 'queued work' => [new PipelineStatusSummary(19, 0, 0, 5, 0), PipelineStatusSummary::CHIP_QUEUE];
        yield 'full-text failures outrank the queue' => [new PipelineStatusSummary(19, 0, 0, 5, 3), PipelineStatusSummary::CHIP_FULL_TEXT];
        yield 'degraded source ties with full text, sources come first' => [new PipelineStatusSummary(18, 1, 0, 5, 3), PipelineStatusSummary::CHIP_SOURCES];
        yield 'failing source outranks all' => [new PipelineStatusSummary(18, 0, 1, 5, 3), PipelineStatusSummary::CHIP_SOURCES];
        yield 'warn of full text over busy queue with ok sources' => [new PipelineStatusSummary(0, 0, 0, 1, 1), PipelineStatusSummary::CHIP_FULL_TEXT];
    }

    #[DataProvider('leadChipProvider')]
    public function testLeadChip(PipelineStatusSummary $summary, string $expected): void
    {
        self::assertSame($expected, $summary->leadChip());
    }

    public function testSeverityOrder(): void
    {
        self::assertSame(0, StatusLevel::Ok->severity());
        self::assertSame(1, StatusLevel::Busy->severity());
        self::assertSame(2, StatusLevel::Warn->severity());
        self::assertSame(3, StatusLevel::Fail->severity());
    }
}
