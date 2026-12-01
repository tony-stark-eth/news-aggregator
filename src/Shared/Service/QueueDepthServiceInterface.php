<?php

declare(strict_types=1);

namespace App\Shared\Service;

interface QueueDepthServiceInterface
{
    /**
     * Messages in the queue of the async_enrich transport. A deep queue makes the model failover
     * skip the free models, so only enrichment jobs travel there.
     */
    public function getEnrichQueueDepth(): int;

    /**
     * Messages in the queue of the async_background transport: embedding and sentiment jobs,
     * which do not count as enrichment backlog (#253).
     */
    public function getBackgroundQueueDepth(): int;
}
