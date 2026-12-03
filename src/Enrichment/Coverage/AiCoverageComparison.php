<?php

declare(strict_types=1);

namespace App\Enrichment\Coverage;

use App\Article\Cluster\CoverageComparisonInterface;
use App\Article\Cluster\StoryCoverage;
use App\Article\Entity\StoryCluster;

/**
 * Decorates the rule-based comparison with the AI comparison stored in story_cluster.coverage_text: an overview and,
 * per member, what it stresses and leaves out. It only reads; CompareCoverageHandler writes the text in the
 * background, so rendering a story never calls a model. Without a (well-formed) stored text the rule-based
 * comparison stays as it is.
 */
final readonly class AiCoverageComparison implements CoverageComparisonInterface
{
    public function __construct(
        private CoverageComparisonInterface $inner,
    ) {
    }

    public function compare(StoryCluster $story, array $members): StoryCoverage
    {
        $coverage = $this->inner->compare($story, $members);
        $text = CoverageText::fromStored($story->getCoverageText());

        return $text instanceof CoverageText ? $coverage->withComparison($text->overview, $text->notes) : $coverage;
    }
}
