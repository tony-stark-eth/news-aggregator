<?php

declare(strict_types=1);

namespace App\Enrichment\Message;

/**
 * Write the AI coverage comparison of one story (async_background).
 */
final readonly class CompareCoverageMessage
{
    public function __construct(
        public int $clusterId,
    ) {
    }
}
