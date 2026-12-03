<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Service;

use App\Article\Repository\ArticleRepositoryInterface;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Article\Service\ExpiredArticleRemover;
use App\Shared\Search\Service\ArticleSearchServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

#[CoversClass(ExpiredArticleRemover::class)]
final class ExpiredArticleRemoverTest extends TestCase
{
    private const int BATCH_SIZE = 500;

    private MockObject&ArticleRepositoryInterface $articleRepository;

    private MockObject&ArticleSearchServiceInterface $searchService;

    private \DateTimeImmutable $cutoff;

    protected function setUp(): void
    {
        $this->articleRepository = $this->createMock(ArticleRepositoryInterface::class);
        $this->searchService = $this->createMock(ArticleSearchServiceInterface::class);
        $this->cutoff = new \DateTimeImmutable('2026-01-04 12:00:00');
    }

    public function testDoesNothingWhenNoArticleIsExpired(): void
    {
        $this->articleRepository->expects(self::once())
            ->method('findExpiredIds')
            ->with($this->cutoff, self::BATCH_SIZE)
            ->willReturn([]);
        $this->articleRepository->expects(self::never())->method('deleteByIds');
        $this->searchService->expects(self::never())->method('removeBatch');

        self::assertSame(0, $this->remover()->removeFetchedBefore($this->cutoff));
    }

    public function testRemovesExpiredArticlesFromDatabaseAndSearchIndex(): void
    {
        $this->articleRepository->expects(self::once())->method('findExpiredIds')->willReturn([3, 7, 9]);
        $this->articleRepository->expects(self::once())->method('deleteByIds')->with([3, 7, 9]);
        $this->searchService->expects(self::once())->method('removeBatch')->with([3, 7, 9]);

        self::assertSame(3, $this->remover()->removeFetchedBefore($this->cutoff));
    }

    public function testKeepsFetchingBatchesUntilOneComesBackShort(): void
    {
        $full = range(1, self::BATCH_SIZE);
        $short = [self::BATCH_SIZE + 1, self::BATCH_SIZE + 2];

        $this->articleRepository->expects(self::exactly(2))
            ->method('findExpiredIds')
            ->willReturnOnConsecutiveCalls($full, $short);

        $deleted = [];
        $this->articleRepository->expects(self::exactly(2))
            ->method('deleteByIds')
            ->willReturnCallback(static function (array $ids) use (&$deleted): void {
                $deleted[] = $ids;
            });
        $this->searchService->expects(self::exactly(2))->method('removeBatch');

        self::assertSame(self::BATCH_SIZE + 2, $this->remover()->removeFetchedBefore($this->cutoff));
        self::assertSame([$full, $short], $deleted);
    }

    public function testStopsAfterAFullBatchWhenNothingIsLeft(): void
    {
        $this->articleRepository->expects(self::exactly(2))
            ->method('findExpiredIds')
            ->willReturnOnConsecutiveCalls(range(1, self::BATCH_SIZE), []);
        $this->articleRepository->expects(self::once())->method('deleteByIds');
        $this->searchService->expects(self::once())->method('removeBatch');

        self::assertSame(self::BATCH_SIZE, $this->remover()->removeFetchedBefore($this->cutoff));
    }

    public function testSearchIndexFailureIsLoggedAndDoesNotStopTheRemainingBatches(): void
    {
        $this->articleRepository->expects(self::exactly(2))
            ->method('findExpiredIds')
            ->willReturnOnConsecutiveCalls(range(1, self::BATCH_SIZE), [900, 901]);
        $this->articleRepository->expects(self::exactly(2))->method('deleteByIds');
        $this->searchService->expects(self::exactly(2))
            ->method('removeBatch')
            ->willThrowException(new \RuntimeException('index is locked'));

        $contexts = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(2))
            ->method('warning')
            ->willReturnCallback(static function (string|\Stringable $message, array $context) use (&$contexts): void {
                $contexts[] = $context;
            });

        self::assertSame(self::BATCH_SIZE + 2, $this->remover($logger)->removeFetchedBefore($this->cutoff));
        self::assertSame([
            [
                'count' => self::BATCH_SIZE,
                'error' => 'index is locked',
            ],
            [
                'count' => 2,
                'error' => 'index is locked',
            ],
        ], $contexts);
    }

    public function testPruneStoriesReturnsTheDeletedStories(): void
    {
        $stories = $this->createMock(StoryClusterRepositoryInterface::class);
        $stories->expects(self::once())->method('pruneAfterArticleRemoval')->willReturn(3);
        $this->articleRepository->expects(self::never())->method('deleteByIds');
        $this->searchService->expects(self::never())->method('removeBatch');

        self::assertSame(3, $this->remover(stories: $stories)->pruneStories());
    }

    private function remover(LoggerInterface $logger = new NullLogger(), ?StoryClusterRepositoryInterface $stories = null): ExpiredArticleRemover
    {
        return new ExpiredArticleRemover(
            $this->articleRepository,
            $this->searchService,
            $logger,
            $stories ?? $this->createStub(StoryClusterRepositoryInterface::class),
        );
    }
}
