<?php

declare(strict_types=1);

namespace App\Article\Cluster;

use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;

/**
 * Compares how the members of a story cover it. RuleBasedCoverageComparison works without a model; the AI
 * comparison of package 15 step 5 decorates it (in App\Enrichment, which may depend on App\Article, not the other
 * way round).
 */
interface CoverageComparisonInterface
{
    /**
     * @param list<Article> $members the members the reader may see, in any order
     */
    public function compare(StoryCluster $story, array $members): StoryCoverage;
}
