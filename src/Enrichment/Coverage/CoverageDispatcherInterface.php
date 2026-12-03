<?php

declare(strict_types=1);

namespace App\Enrichment\Coverage;

/**
 * Finds the stories that need an AI coverage comparison and queues one job for each.
 */
interface CoverageDispatcherInterface
{
    /**
     * @return list<int> up to $limit story ids, without queuing anything
     */
    public function candidates(int $limit): array;

    /**
     * Marks up to $limit stories as requested, counts them against the daily cap and queues their jobs.
     *
     * @return list<int> the queued story ids
     */
    public function dispatch(int $limit): array;
}
