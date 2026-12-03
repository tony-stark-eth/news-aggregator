<?php

declare(strict_types=1);

namespace App\Enrichment\Coverage;

use App\Article\Cluster\CoverageCriteria;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Enrichment\Message\CompareCoverageMessage;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The stories are marked (coverage_requested_at) and counted before their jobs are queued, so a slow worker never
 * gets the same story twice and the daily cap holds even when a job fails (#253).
 */
final readonly class CoverageDispatcher implements CoverageDispatcherInterface
{
    public function __construct(
        private StoryClusterRepositoryInterface $stories,
        private MessageBusInterface $messageBus,
        private CoverageBudgetInterface $budget,
        private ClockInterface $clock,
    ) {
    }

    public function candidates(int $limit): array
    {
        return $this->stories->findCoverageCandidates(CoverageCriteria::at($this->clock->now()), $limit);
    }

    public function dispatch(int $limit): array
    {
        $ids = $this->candidates($limit);
        if ($ids === []) {
            return [];
        }

        $this->stories->markCoverageRequested($ids, $this->clock->now());
        $this->budget->spend(\count($ids));
        foreach ($ids as $id) {
            $this->messageBus->dispatch(new CompareCoverageMessage($id));
        }

        return $ids;
    }
}
