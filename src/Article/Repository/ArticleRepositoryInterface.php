<?php

declare(strict_types=1);

namespace App\Article\Repository;

use App\Article\Entity\Article;
use App\Article\ValueObject\EnrichmentThroughput;
use App\User\Entity\User;

interface ArticleRepositoryInterface
{
    public function findById(int $id): ?Article;

    /**
     * The URLs among $urls that are stored already.
     *
     * @param list<string> $urls
     *
     * @return list<string>
     */
    public function findExistingUrls(array $urls): array;

    /**
     * Title (as the feed delivered it) and fingerprint of the source's newest $limit articles, newest first.
     *
     * @return list<array{title: string, fingerprint: string|null}>
     */
    public function findDuplicateKeysOfSource(int $sourceId, int $limit): array;

    /**
     * @param list<string> $categorySlugs
     *
     * @return list<Article>
     */
    public function findForDigest(?\DateTimeImmutable $since, array $categorySlugs, int $limit, ?int $sentimentSlider = null): array;

    /**
     * @return list<Article>
     */
    public function findBatched(int $limit, int $offset): array;

    /**
     * Without the articles the mute rules of $mutedFor hide, when given.
     *
     * @param list<int> $ids
     *
     * @return list<Article>
     */
    public function findByIds(array $ids, ?User $mutedFor = null): array;

    /**
     * The members of a story in the order they were reported (`COALESCE(published_at, fetched_at)`, then id), with
     * source and category; without the articles the mute rules of $mutedFor hide, when given.
     *
     * @return list<Article>
     */
    public function findStoryMembers(int $clusterId, ?User $mutedFor = null): array;

    /**
     * Articles fetched since $since that a mute rule of the user hides, newest first.
     *
     * @return list<Article>
     */
    public function findMuted(User $user, \DateTimeImmutable $since, int $limit): array;

    /**
     * Without the articles the mute rules of $mutedFor hide, when given (MuteRuleRepository::notMutedCondition()).
     *
     * @return list<Article>
     */
    public function findPaginated(?string $categorySlug, ?User $unreadForUser, int $page, int $limit, ?int $sourceId = null, ?User $bookmarkedForUser = null, ?int $sentimentSlider = null, ?User $mutedFor = null): array;

    public function countSince(\DateTimeImmutable $since): int;

    /**
     * @return list<Article>
     */
    public function findWithoutTranslations(int $limit): array;

    public function save(Article $article, bool $flush = false): void;

    /**
     * IDs of articles fetched before the cutoff that no user has bookmarked, oldest first.
     *
     * @return list<int>
     */
    public function findExpiredIds(\DateTimeImmutable $cutoff, int $limit): array;

    /**
     * Deletes the articles together with the read states and notification logs that point at them.
     *
     * @param list<int> $ids
     */
    public function deleteByIds(array $ids): void;

    public function flush(): void;

    /**
     * failed_fulltext counts only articles fetched from the feed at or after $failedSince: an old
     * failure needs no action, the article shows the feed text (#273).
     *
     * @return array{pending_fulltext: int, pending_enrichment: int, failed_fulltext: int}
     */
    public function getPipelineStats(\DateTimeImmutable $failedSince): array;

    public function isConnectionHealthy(): bool;

    public function clear(): void;

    /**
     * @return array{total: int, fetched: int, failed: int, pending: int, skipped: int, no_status: int}
     */
    public function getFullTextStats(): array;

    /**
     * @return array{total: int, ai: int, rule_based: int, pending: int, complete: int, no_method: int}
     */
    public function getEnrichmentStats(): array;

    /**
     * Articles whose enrichment completed in the $hours before $now.
     *
     * @param positive-int $hours
     */
    public function getEnrichmentThroughput(\DateTimeImmutable $now, int $hours): EnrichmentThroughput;

    /**
     * with_embedding counts vectors of $model, outdated counts vectors of other models.
     *
     * @return array{total: int, with_embedding: int, outdated: int, without_embedding: int}
     */
    public function getEmbeddingStats(string $model): array;

    /**
     * Ids of articles without a vector or with a vector of another model, newest first. An
     * article whose embedding job was queued at or after $requestedBefore is left out, so a
     * queued job is not queued again and a failing article waits before it is tried again.
     *
     * @return list<int>
     */
    public function findIdsNeedingEmbedding(string $model, int $limit, ?\DateTimeImmutable $requestedBefore = null): array;

    /**
     * @param list<int> $ids
     */
    public function markEmbeddingRequested(array $ids, \DateTimeImmutable $requestedAt): void;

    /**
     * @return list<Article>
     */
    public function findWithoutSentiment(int $limit): array;

    /**
     * Ids of articles without a sentiment score whose sentiment job was never queued. Scoring
     * is rule-based and gives the same result again, so an article is queued only once.
     *
     * @return list<int>
     */
    public function findIdsWithoutSentiment(int $limit): array;

    /**
     * @param list<int> $ids
     */
    public function markSentimentRequested(array $ids, \DateTimeImmutable $requestedAt): void;

    /**
     * @return array{average: float, positive: int, neutral: int, negative: int}
     */
    public function getSentimentDistribution(\DateTimeImmutable $since): array;

    /**
     * waiting: unscored articles the sentiment backfill has not queued yet; the other unscored
     * ones were scored and contain no sentiment words.
     *
     * @return array{total: int, scored: int, unscored: int, waiting: int}
     */
    public function getSentimentStats(): array;
}
