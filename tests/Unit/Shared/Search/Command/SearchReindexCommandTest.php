<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Search\Command;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Shared\Entity\Category;
use App\Shared\Search\Command\SearchReindexCommand;
use App\Shared\Search\Service\ArticleSearchServiceInterface;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(SearchReindexCommand::class)]
final class SearchReindexCommandTest extends TestCase
{
    public function testIndexesEveryBatchInOneCallAndClearsBetweenBatches(): void
    {
        $firstBatch = $this->createArticles(100);
        $secondBatch = $this->createArticles(30);

        $repository = $this->createMock(ArticleRepositoryInterface::class);
        $repository->expects(self::exactly(2))
            ->method('findBatched')
            ->willReturnMap([
                [100, 0, $firstBatch],
                [100, 100, $secondBatch],
            ]);
        $repository->expects(self::exactly(2))->method('clear');

        $indexed = [];
        $searchService = $this->createMock(ArticleSearchServiceInterface::class);
        $searchService->expects(self::never())->method('index');
        $searchService->expects(self::exactly(2))
            ->method('indexBatch')
            ->willReturnCallback(static function (iterable $articles) use (&$indexed): void {
                $indexed[] = $articles;
            });

        $tester = new CommandTester(new SearchReindexCommand($repository, $searchService));
        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame([$firstBatch, $secondBatch], $indexed);
        self::assertStringContainsString('Reindexed 130 articles.', $tester->getDisplay());
        self::assertStringNotContainsString(' MB', $tester->getDisplay());
    }

    public function testStopsAfterFirstBatchWhenItIsNotFull(): void
    {
        $repository = $this->createMock(ArticleRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findBatched')
            ->with(100, 0)
            ->willReturn([]);

        $searchService = $this->createStub(ArticleSearchServiceInterface::class);

        $tester = new CommandTester(new SearchReindexCommand($repository, $searchService));
        $tester->execute([]);

        self::assertStringContainsString('Reindexed 0 articles.', $tester->getDisplay());
    }

    public function testVerboseOutputReportsProgressAndMemory(): void
    {
        $repository = $this->createStub(ArticleRepositoryInterface::class);
        $repository->method('findBatched')->willReturn($this->createArticles(2));

        $tester = new CommandTester(new SearchReindexCommand($repository, $this->createStub(ArticleSearchServiceInterface::class)));
        $tester->execute([], [
            'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
        ]);

        self::assertMatchesRegularExpression('/^2 articles, \d+\.\d MB$/m', $tester->getDisplay());
    }

    /**
     * @return list<Article>
     */
    private function createArticles(int $count): array
    {
        $category = new Category('News', 'news', 10, '#3B82F6');
        $source = new Source('Test Source', 'https://example.com/feed', $category, new \DateTimeImmutable('2026-03-01T10:00:00+00:00'));

        $articles = [];
        for ($i = 0; $i < $count; $i++) {
            $articles[] = new Article('Title ' . $i, 'https://example.com/' . $i, $source, new \DateTimeImmutable('2026-03-01T10:00:00+00:00'));
        }

        return $articles;
    }
}
