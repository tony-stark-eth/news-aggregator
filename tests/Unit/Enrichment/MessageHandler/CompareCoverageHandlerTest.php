<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enrichment\MessageHandler;

use App\Article\Cluster\CoverageCriteria;
use App\Article\Cluster\CoverageNote;
use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Enrichment\Coverage\CoverageText;
use App\Enrichment\Coverage\CoverageWriterInterface;
use App\Enrichment\Message\CompareCoverageMessage;
use App\Enrichment\MessageHandler\CompareCoverageHandler;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(CompareCoverageHandler::class)]
#[UsesClass(CompareCoverageMessage::class)]
#[UsesClass(CoverageCriteria::class)]
#[UsesClass(CoverageText::class)]
#[UsesClass(CoverageNote::class)]
final class CompareCoverageHandlerTest extends TestCase
{
    public function testAnAcceptedTextIsStoredWithTheSourceCountAndCounted(): void
    {
        $story = $this->story(sources: 4);
        $members = [$this->article()];
        $text = new CoverageText('They agree.', [
            1 => new CoverageNote('A', null),
        ], 'model/a');
        $stories = $this->stories($story);
        $stories->expects(self::once())->method('save')->with($story);
        $writer = $this->createMock(CoverageWriterInterface::class);
        $writer->expects(self::once())->method('write')->with($members)->willReturn($text);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')->with(
            self::stringContains('Stored the coverage comparison'),
            self::callback(static fn (array $context): bool => $context === [
                'id' => 7,
                'sources' => 4,
                'run' => 1,
            ]),
        );

        $this->handler($stories, $writer, $logger, $members)(new CompareCoverageMessage(7));

        self::assertSame($text->toArray(), $story->getCoverageText());
        self::assertSame(4, $story->getCoverageSourceCount());
        self::assertSame(1, $story->getCoverageRuns());
    }

    public function testAFailedOrRejectedCallStoresNothing(): void
    {
        $story = $this->story(sources: 3);
        $stories = $this->stories($story);
        $stories->expects(self::never())->method('save');
        $writer = $this->createMock(CoverageWriterInterface::class);
        $writer->expects(self::once())->method('write')->willReturn(null);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method(self::anything());

        $this->handler($stories, $writer, $logger)(new CompareCoverageMessage(7));

        self::assertNull($story->getCoverageText());
        self::assertSame(0, $story->getCoverageRuns());
    }

    public function testAStoryThatNeedsNoTextIsSkippedWithoutACall(): void
    {
        $stories = $this->stories($this->story(sources: 2));
        $stories->expects(self::never())->method('save');

        $this->assertSkipped($stories);
    }

    public function testAStoryThatIsGoneIsSkipped(): void
    {
        $stories = $this->stories(null);
        $stories->expects(self::never())->method('save');

        $this->assertSkipped($stories);
    }

    private function assertSkipped(StoryClusterRepositoryInterface $stories): void
    {
        $writer = $this->createMock(CoverageWriterInterface::class);
        $writer->expects(self::never())->method('write');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug')->with(
            self::stringContains('skipped'),
            self::callback(static fn (array $context): bool => $context === [
                'id' => 7,
            ]),
        );

        $this->handler($stories, $writer, $logger)(new CompareCoverageMessage(7));
    }

    /**
     * @return StoryClusterRepositoryInterface&MockObject
     */
    private function stories(?StoryCluster $story): StoryClusterRepositoryInterface
    {
        $stories = $this->createMock(StoryClusterRepositoryInterface::class);
        $stories->expects(self::once())->method('findById')->with(7)->willReturn($story);

        return $stories;
    }

    /**
     * @param list<Article> $members
     */
    private function handler(StoryClusterRepositoryInterface $stories, CoverageWriterInterface $writer, LoggerInterface $logger, array $members = []): CompareCoverageHandler
    {
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $articles->method('findStoryMembers')->willReturnCallback(static fn (int $clusterId): array => $clusterId === 7 ? $members : []);

        return new CompareCoverageHandler($stories, $articles, $writer, $logger);
    }

    private function story(int $sources): StoryCluster
    {
        $story = new StoryCluster(new \DateTimeImmutable('2026-12-03 10:00:00'), new \DateTimeImmutable('2026-12-03 11:00:00'));
        $story->updateCounts($sources + 1, $sources);

        return $story;
    }

    private function article(): Article
    {
        $category = new Category('World', 'world', 10, '#3B82F6');

        return new Article('Storm', 'https://example.com/1', new Source('Wire', 'https://example.com/feed', $category, new \DateTimeImmutable()), new \DateTimeImmutable());
    }
}
