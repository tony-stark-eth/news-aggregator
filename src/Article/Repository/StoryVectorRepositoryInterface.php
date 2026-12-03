<?php

declare(strict_types=1);

namespace App\Article\Repository;

use App\Article\Cluster\StoryVectorArticle;

/**
 * The vectors the embedding refinement of stories reads (App\Article\Cluster\StoryClusterRefiner).
 */
interface StoryVectorRepositoryInterface
{
    /**
     * The article with its vector, or null when it has no vector of $model.
     */
    public function findVectorArticle(int $articleId, string $model): ?StoryVectorArticle;

    /**
     * The story's members, lowest id first; a member without a vector of $model has none.
     *
     * @return list<StoryVectorArticle>
     */
    public function findMemberVectors(int $clusterId, string $model): array;

    /**
     * The articles an embedding join of $article may pick, streamed one by one: a vector of $model, another source,
     * reported within RuleBasedStoryClusterer::WINDOW_SECONDS of $article, and outside a story or in one that started
     * at most RuleBasedStoryClusterer::MAX_CLUSTER_AGE_DAYS before $article. A database error can surface while iterating.
     *
     * @return iterable<StoryVectorArticle>
     */
    public function findVectorCandidates(StoryVectorArticle $article, string $model): iterable;
}
