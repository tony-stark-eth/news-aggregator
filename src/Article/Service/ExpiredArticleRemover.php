<?php

declare(strict_types=1);

namespace App\Article\Service;

use App\Article\Repository\ArticleRepositoryInterface;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Shared\Search\Service\ArticleSearchServiceInterface;
use App\Shared\Service\ExpiredArticleRemoverInterface;
use Psr\Log\LoggerInterface;

final readonly class ExpiredArticleRemover implements ExpiredArticleRemoverInterface
{
    /**
     * Small enough that a first run over a large backlog neither holds one long
     * transaction nor sends one huge write to the search index.
     */
    private const int BATCH_SIZE = 500;

    public function __construct(
        private ArticleRepositoryInterface $articleRepository,
        private ArticleSearchServiceInterface $searchService,
        private LoggerInterface $logger,
        private StoryClusterRepositoryInterface $storyClusterRepository,
    ) {
    }

    public function removeFetchedBefore(\DateTimeImmutable $cutoff): int
    {
        $removed = 0;

        do {
            $ids = $this->articleRepository->findExpiredIds($cutoff, self::BATCH_SIZE);
            if ($ids === []) {
                break;
            }

            $this->articleRepository->deleteByIds($ids);
            $removed += \count($ids);

            try {
                $this->searchService->removeBatch($ids);
            } catch (\Throwable $e) {
                // The rows are gone and a stale index entry only resolves to nothing,
                // so this must not stop the remaining batches
                $this->logger->warning('Could not remove {count} expired articles from the search index: {error}', [
                    'count' => \count($ids),
                    'error' => $e->getMessage(),
                ]);
            }
        } while (\count($ids) === self::BATCH_SIZE);

        return $removed;
    }

    public function pruneStories(): int
    {
        return $this->storyClusterRepository->pruneAfterArticleRemoval();
    }
}
