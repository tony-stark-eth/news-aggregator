<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enrichment\Coverage;

use App\Article\Cluster\CoverageComparisonInterface;
use App\Article\Cluster\CoverageMember;
use App\Article\Cluster\CoverageNote;
use App\Article\Cluster\StoryCoverage;
use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;
use App\Enrichment\Coverage\AiCoverageComparison;
use App\Enrichment\Coverage\CoverageText;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AiCoverageComparison::class)]
#[CoversClass(StoryCoverage::class)]
#[CoversClass(CoverageMember::class)]
#[UsesClass(CoverageText::class)]
#[UsesClass(CoverageNote::class)]
final class AiCoverageComparisonTest extends TestCase
{
    private const string NOW = '2026-12-03 10:00:00+00:00';

    public function testWithoutAStoredTextTheRuleBasedCoverageStays(): void
    {
        $story = new StoryCluster(new \DateTimeImmutable(self::NOW), new \DateTimeImmutable(self::NOW));
        $coverage = $this->coverage();

        self::assertSame($coverage, $this->decorator($story, $coverage)->compare($story, []));
    }

    public function testAMalformedStoredTextLeavesTheRuleBasedCoverage(): void
    {
        $story = $this->story([
            'overview' => 'They agree.',
            'sources' => [[
                'article_id' => 'eleven',
            ]],
        ]);
        $coverage = $this->coverage();

        self::assertSame($coverage, $this->decorator($story, $coverage)->compare($story, []));
    }

    public function testTheStoredTextAddsTheOverviewAndTheNotesOfTheVisibleMembers(): void
    {
        $story = $this->story([
            'overview' => 'They agree on the storm.',
            'sources' => [
                [
                    'article_id' => 11,
                    'stresses' => 'The ferries.',
                    'omits' => null,
                ],
                [
                    'article_id' => 99,
                    'stresses' => 'A muted member.',
                    'omits' => 'Nothing.',
                ],
            ],
        ]);
        $coverage = $this->coverage();

        $compared = $this->decorator($story, $coverage)->compare($story, []);

        self::assertSame('They agree on the storm.', $compared->overview);
        self::assertEquals(new CoverageNote('The ferries.', null), $compared->members[0]->note);
        self::assertNull($compared->members[1]->note);
        self::assertSame($coverage->members[0]->article, $compared->members[0]->article);
        self::assertSame(['storm'], $compared->members[0]->stresses);
        self::assertSame('+2 h', $compared->members[1]->offset);
        self::assertSame('Original', $compared->members[1]->originalHeadline);
        self::assertSame('Wire', $compared->members[1]->sameTextAs);
        self::assertSame($coverage->members[1]->seenAt, $compared->members[1]->seenAt);
        self::assertSame('Second', $compared->members[1]->headline);
        self::assertSame(3, $compared->sourceCount);
        self::assertSame($coverage->firstSeenAt, $compared->firstSeenAt);
        self::assertSame($coverage->lastSeenAt, $compared->lastSeenAt);
        self::assertNull($compared->sentiment);
        self::assertNull($coverage->overview);
    }

    /**
     * @param array<string, mixed> $coverageText
     */
    private function story(array $coverageText): StoryCluster
    {
        $story = new StoryCluster(new \DateTimeImmutable(self::NOW), new \DateTimeImmutable(self::NOW));
        $story->storeCoverage($coverageText, 3);

        return $story;
    }

    private function decorator(StoryCluster $story, StoryCoverage $coverage): AiCoverageComparison
    {
        $inner = $this->createMock(CoverageComparisonInterface::class);
        $inner->expects(self::once())->method('compare')->with($story, [])->willReturn($coverage);

        return new AiCoverageComparison($inner);
    }

    private function coverage(): StoryCoverage
    {
        $now = new \DateTimeImmutable(self::NOW);

        return new StoryCoverage(
            [
                new CoverageMember($this->article(11), $now, 'first', 'First', null, null, ['storm']),
                new CoverageMember($this->article(12), $now->modify('+2 hours'), '+2 h', 'Second', 'Original', 'Wire', []),
            ],
            3,
            $now,
            $now->modify('+2 hours'),
            null,
        );
    }

    private function article(int $id): Article
    {
        $category = new Category('World', 'world', 10, '#3B82F6');
        $article = new Article('Title ' . $id, 'https://example.com/' . $id, new Source('Source', 'https://example.com/feed', $category, new \DateTimeImmutable(self::NOW)), new \DateTimeImmutable(self::NOW));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);

        return $article;
    }
}
