<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * Refines the rule-based stories with embeddings once an article has a vector (docs/todo/package-15-story-clusters.md,
 * step 4). Only vectors of $model count; without one nothing changes.
 */
interface StoryClusterRefinerInterface
{
    public function refine(int $articleId, string $model): StoryRefinement;
}
