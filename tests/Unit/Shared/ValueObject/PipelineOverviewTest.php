<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\ValueObject;

use App\Shared\ValueObject\PipelineOverview;
use App\Shared\ValueObject\PipelineState;
use App\Shared\ValueObject\StatusLevel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PipelineOverview::class)]
final class PipelineOverviewTest extends TestCase
{
    /**
     * @return iterable<string, array{list<StatusLevel>, StatusLevel, int, string}>
     */
    public static function overviews(): iterable
    {
        yield 'nothing' => [[], StatusLevel::Ok, 0, 'All pipelines run normally.'];
        yield 'all ok' => [[StatusLevel::Ok, StatusLevel::Ok], StatusLevel::Ok, 0, 'All pipelines run normally.'];
        yield 'busy' => [[StatusLevel::Ok, StatusLevel::Busy, StatusLevel::Ok], StatusLevel::Busy, 0, 'All pipelines run; some work is queued.'];
        yield 'one warning' => [[StatusLevel::Busy, StatusLevel::Warn, StatusLevel::Ok], StatusLevel::Warn, 1, '1 pipeline needs attention.'];
        yield 'failure first' => [[StatusLevel::Fail, StatusLevel::Warn, StatusLevel::Busy], StatusLevel::Fail, 2, '2 pipelines need attention.'];
        yield 'failure last' => [[StatusLevel::Warn, StatusLevel::Ok, StatusLevel::Fail], StatusLevel::Fail, 2, '2 pipelines need attention.'];
    }

    /**
     * @param list<StatusLevel> $levels
     */
    #[DataProvider('overviews')]
    public function testTheWorstLightLeads(array $levels, StatusLevel $level, int $attention, string $headline): void
    {
        $overview = new PipelineOverview(array_map(
            static fn (StatusLevel $level): PipelineState => new PipelineState('key', 'Title', $level, 'Sentence.'),
            $levels,
        ));

        self::assertSame($level, $overview->level());
        self::assertSame($attention, $overview->attentionCount());
        self::assertSame($headline, $overview->headline());
    }
}
