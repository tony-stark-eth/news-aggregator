<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * What StoryClusterRefiner changed for one article: it left its story, joined one, or both (it left a story whose
 * members it does not resemble and joined another).
 */
final readonly class StoryRefinement
{
    public function __construct(
        public bool $detached = false,
        public bool $joined = false,
    ) {
    }
}
