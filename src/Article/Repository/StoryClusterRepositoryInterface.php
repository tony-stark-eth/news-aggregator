<?php

declare(strict_types=1);

namespace App\Article\Repository;

use App\Article\Cluster\CoverageCriteria;
use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryLead;
use App\Article\Entity\StoryCluster;

interface StoryClusterRepositoryInterface
{
    public function findById(int $id): ?StoryCluster;

    /**
     * The story the article belongs to now, or null.
     */
    public function findByArticle(int $articleId): ?StoryCluster;

    /**
     * The ids of the cluster's members, lowest first.
     *
     * @return list<int>
     */
    public function findMemberIds(int $clusterId): array;

    /**
     * The cluster's members, lowest id first.
     *
     * @return list<StoryArticle>
     */
    public function findMembers(int $clusterId): array;

    /**
     * The newest $limit articles published (or, without a date, fetched) since $since, newest first.
     *
     * @return list<StoryArticle>
     */
    public function findStoryArticles(\DateTimeImmutable $since, int $limit): array;

    /**
     * The cluster's start and its first member (lowest id).
     */
    public function findLead(int $clusterId): ?StoryLead;

    /**
     * Stores a new cluster, so that it has an id.
     */
    public function save(StoryCluster $cluster): void;

    /**
     * Puts the articles into the cluster and stores its new counts and lift (StoryLift).
     *
     * @param list<int> $articleIds
     */
    public function attach(StoryCluster $cluster, array $articleIds): void;

    /**
     * Recomputes and stores the time the story is lifted to (StoryLift), from its members.
     */
    public function relift(StoryCluster $cluster): void;

    /**
     * Moves every member of $from into $into and deletes $from. The caller attaches again afterwards, which updates
     * the counts of $into.
     */
    public function merge(StoryCluster $from, StoryCluster $into): void;

    /**
     * Takes the article out of the story. The story gets its counts, time span and lift recomputed, or, with fewer
     * than two members left, is dissolved (the last member leaves, the story is deleted). Returns whether it remains.
     */
    public function detach(StoryCluster $cluster, int $articleId): bool;

    /**
     * After articles were deleted: recomputes the counts, detaches the last member of clusters with fewer than two
     * members left and deletes those clusters. Returns the number of deleted clusters.
     */
    public function pruneAfterArticleRemoval(): int;

    /**
     * Up to $limit stories that need an AI coverage comparison (CoverageCriteria), never requested first, then the
     * ones with the most sources.
     *
     * @return list<int>
     */
    public function findCoverageCandidates(CoverageCriteria $criteria, int $limit): array;

    /**
     * Sets coverage_requested_at, before the jobs are queued, so a story is not queued twice (#253).
     *
     * @param list<int> $clusterIds
     */
    public function markCoverageRequested(array $clusterIds, \DateTimeImmutable $requestedAt): void;
}
