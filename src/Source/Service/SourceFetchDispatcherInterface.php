<?php

declare(strict_types=1);

namespace App\Source\Service;

use App\Source\Entity\Source;

interface SourceFetchDispatcherInterface
{
    /**
     * Queue a fetch for each source and remember when, so the due-source dispatcher does not
     * queue it again before its interval has passed. Sources without an id are skipped.
     *
     * @param iterable<Source> $sources
     *
     * @return int the number of fetches queued
     */
    public function dispatch(iterable $sources): int;
}
