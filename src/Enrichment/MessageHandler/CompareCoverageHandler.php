<?php

declare(strict_types=1);

namespace App\Enrichment\MessageHandler;

use App\Article\Cluster\CoverageCriteria;
use App\Article\Entity\StoryCluster;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Enrichment\Coverage\CoverageText;
use App\Enrichment\Coverage\CoverageWriterInterface;
use App\Enrichment\Message\CompareCoverageMessage;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Writes and stores a story's AI coverage comparison, with every member (mute rules are per reader and apply when the
 * page is rendered). The story is checked again, since it may have lost sources or got its text since it was queued.
 * Never throws for a failed call: a retry would be a second paid call; app:compare-coverage queues it again later.
 */
#[AsMessageHandler]
final readonly class CompareCoverageHandler
{
    public function __construct(
        private StoryClusterRepositoryInterface $stories,
        private ArticleRepositoryInterface $articles,
        private CoverageWriterInterface $writer,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(CompareCoverageMessage $message): void
    {
        $story = $this->stories->findById($message->clusterId);
        if (! $story instanceof StoryCluster || ! CoverageCriteria::needsText($story)) {
            $this->logger->debug('Coverage comparison skipped: story {id} is gone or needs none', [
                'id' => $message->clusterId,
            ]);

            return;
        }

        $text = $this->writer->write($this->articles->findStoryMembers($message->clusterId));
        if (! $text instanceof CoverageText) {
            return;
        }

        $story->storeCoverage($text->toArray(), $story->getSourceCount());
        $this->stories->save($story);

        $this->logger->info('Stored the coverage comparison of story {id} ({sources} sources, run {run})', [
            'id' => $message->clusterId,
            'sources' => $story->getSourceCount(),
            'run' => $story->getCoverageRuns(),
        ]);
    }
}
