<?php

declare(strict_types=1);

namespace App\Article\Cluster;

use App\Article\Entity\StoryCluster;
use App\Article\Mercure\StoryUpdateAnnouncer;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Article\Repository\StoryVectorRepositoryInterface;

/**
 * Embeddings refine the rule-based stories, never required (docs/todo/package-15-story-clusters.md, step 4). Once an
 * article has a vector of the configured model, a member that resembles nobody in its story leaves it
 * (StoryDetachRule), and an article outside a story joins the story of its most similar article from another source
 * within RuleBasedStoryClusterer's window (cosine ≥ JOIN_SIMILARITY), or forms one with it. No shared title tokens
 * are needed, so coverage in other languages joins. Stories are never merged here. An article that just left a story
 * cannot go back to it: it is below StoryDetachRule::MEMBER_SIMILARITY to each of its members with a vector, which is
 * lower than JOIN_SIMILARITY. Cosine runs in PHP over the TEXT column, streamed row by row, so SQLite works the same.
 */
final readonly class StoryClusterRefiner implements StoryClusterRefinerInterface
{
    /**
     * Calibrated on the dev data of 2026-12-03 (nemotron-3.5-embed-1b): every sampled nearest pair from another
     * source above it reported the same event; below 0.70 features about the same person or place appear.
     */
    public const float JOIN_SIMILARITY = 0.72;

    public function __construct(
        private StoryClusterRepositoryInterface $stories,
        private StoryVectorRepositoryInterface $vectors,
        private StoryUpdateAnnouncer $announcer,
    ) {
    }

    public function refine(int $articleId, string $model): StoryRefinement
    {
        $article = $model === '' ? null : $this->vectors->findVectorArticle($articleId, $model);
        if (! $article instanceof StoryVectorArticle || ! $article->vector instanceof StoryVector) {
            return new StoryRefinement();
        }

        $detached = $this->detach($article, $model);
        if ($article->clusterId !== null && ! $detached) {
            return new StoryRefinement();
        }

        return new StoryRefinement($detached, $this->join($article, $model));
    }

    private function detach(StoryVectorArticle $article, string $model): bool
    {
        $story = $article->clusterId === null ? null : $this->stories->findById($article->clusterId);
        if (! $story instanceof StoryCluster || ! StoryDetachRule::applies($article, $this->vectors->findMemberVectors((int) $story->getId(), $model))) {
            return false;
        }

        $this->stories->detach($story, $article->id);

        return true;
    }

    private function join(StoryVectorArticle $article, string $model): bool
    {
        $match = $this->bestMatch($article, $model);
        if (! $match instanceof StoryVectorArticle) {
            return false;
        }

        $story = $match->clusterId === null ? null : $this->stories->findById($match->clusterId);
        if ($story instanceof StoryCluster) {
            $story->recordSeen($article->seenAt);
            $this->stories->attach($story, [$article->id]);
        } else {
            $story = new StoryCluster($match->seenAt, $article->seenAt);
            $this->stories->save($story);
            $this->stories->attach($story, [$match->id, $article->id]);
        }

        $this->announcer->announce($story, $article->id);

        return true;
    }

    /**
     * The candidate with the highest similarity of at least JOIN_SIMILARITY, the first one on a tie. The candidates
     * are streamed, so only the best one stays in memory.
     */
    private function bestMatch(StoryVectorArticle $article, string $model): ?StoryVectorArticle
    {
        $best = null;
        $bestSimilarity = self::JOIN_SIMILARITY;
        foreach ($this->vectors->findVectorCandidates($article, $model) as $candidate) {
            $similarity = $article->similarity($candidate) ?? 0.0;
            if ($similarity > $bestSimilarity || (! $best instanceof StoryVectorArticle && $similarity >= $bestSimilarity)) {
                $best = $candidate;
                $bestSimilarity = $similarity;
            }
        }

        return $best;
    }
}
