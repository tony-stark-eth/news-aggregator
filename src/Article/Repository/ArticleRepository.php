<?php

declare(strict_types=1);

namespace App\Article\Repository;

use App\Article\Cluster\StoryClusterCondition;
use App\Article\Cluster\StoryFilter;
use App\Article\Entity\Article;
use App\Article\ValueObject\EnrichmentThroughput;
use App\Shared\ValueObject\EnrichmentMethod;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use App\User\Repository\MuteRuleRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Article>
 */
final class ArticleRepository extends ServiceEntityRepository implements ArticleRepositoryInterface
{
    /**
     * When the article was reported: published, or fetched without a date.
     */
    private const string REPORTED_AT = 'COALESCE(a.publishedAt, a.fetchedAt)';

    /**
     * Where a card sorts newest first: the story's lift (alias sc, the joined cluster) when it is later than the
     * article's own time. A NULL lift fails the comparison and falls to the article's time (PostgreSQL and SQLite).
     */
    private const string LISTED_AT = 'CASE WHEN sc.liftedAt > ' . self::REPORTED_AT . ' THEN sc.liftedAt ELSE ' . self::REPORTED_AT . ' END';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Article::class);
    }

    public function findById(int $id): ?Article
    {
        return $this->find($id);
    }

    public function findExistingUrls(array $urls): array
    {
        if ($urls === []) {
            return [];
        }

        /** @var list<string> */
        return $this->createQueryBuilder('a')
            ->select('a.url')
            ->where('a.url IN (:urls)')
            ->setParameter('urls', $urls, ArrayParameterType::STRING)
            ->getQuery()
            ->getSingleColumnResult();
    }

    public function findDuplicateKeysOfSource(int $sourceId, int $limit): array
    {
        /** @var list<array{title: string, fingerprint: string|null}> */
        return $this->createQueryBuilder('a')
            ->select('COALESCE(a.titleOriginal, a.title) AS title', 'a.fingerprint')
            ->where('a.source = :source')
            ->setParameter('source', $sourceId)
            ->orderBy('a.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * @param list<string> $categorySlugs
     *
     * @return list<Article>
     */
    public function findForDigest(?\DateTimeImmutable $since, array $categorySlugs, int $limit, ?int $sentimentSlider = null): array
    {
        $qb = $this->createQueryBuilder('a')
            ->join('a.source', 's')
            ->leftJoin('a.category', 'c')
            ->setMaxResults($limit);

        if ($sentimentSlider !== null && $sentimentSlider !== 0) {
            $sliderFactor = $sentimentSlider / 10.0;
            $qb->addSelect('(COALESCE(a.sentimentScore, 0) * :sliderFactor) AS HIDDEN sentimentBoost')
                ->setParameter('sliderFactor', $sliderFactor)
                ->orderBy('sentimentBoost', 'DESC')
                ->addOrderBy('a.score', 'DESC');
        } else {
            $qb->orderBy('a.score', 'DESC');
        }

        $stories = StoryFilter::none();
        if ($since instanceof \DateTimeImmutable) {
            $qb->andWhere('a.fetchedAt > :since')
                ->setParameter('since', $since);
            $stories = $stories->fetchedAfter('since');
        }

        if ($categorySlugs !== []) {
            $qb->andWhere('c.slug IN (:cats)')
                ->setParameter('cats', $categorySlugs);
            $stories = $stories->inCategories('cats');
        }

        // One article per story
        $qb->andWhere(StoryClusterCondition::representative('a', $stories));

        /** @var list<Article> */
        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<Article>
     */
    public function findBatched(int $limit, int $offset): array
    {
        /** @var list<Article> */
        return $this->createQueryBuilder('a')
            ->orderBy('a.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<int> $ids
     *
     * @return list<Article>
     */
    public function findByIds(array $ids, ?User $mutedFor = null): array
    {
        if ($ids === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('a')
            ->where('a.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('a.score', 'DESC');
        $this->excludeMuted($qb, $mutedFor);

        /** @var list<Article> */
        return $qb->getQuery()->getResult();
    }

    public function findStoryMembers(int $clusterId, ?User $mutedFor = null): array
    {
        $qb = $this->createQueryBuilder('a')
            ->addSelect('s', 'c', 'COALESCE(a.publishedAt, a.fetchedAt) AS HIDDEN reportedAt')
            ->join('a.source', 's')
            ->leftJoin('a.category', 'c')
            ->where('a.cluster = :cluster')
            ->setParameter('cluster', $clusterId)
            ->orderBy('reportedAt', 'ASC')
            ->addOrderBy('a.id', 'ASC');
        $this->excludeMuted($qb, $mutedFor);

        /** @var list<Article> */
        return $qb->getQuery()->getResult();
    }

    public function findMuted(User $user, \DateTimeImmutable $since, int $limit): array
    {
        /** @var list<Article> */
        return $this->createQueryBuilder('a')
            ->addSelect('s', 'c')
            ->join('a.source', 's')
            ->leftJoin('a.category', 'c')
            ->where('a.fetchedAt >= :since')
            ->andWhere(MuteRuleRepository::mutedCondition('a', 'muteUser'))
            ->setParameter('since', $since)
            ->setParameter('muteUser', $user)
            ->orderBy('a.fetchedAt', 'DESC')
            ->addOrderBy('a.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Article>
     */
    public function findPaginated(?string $categorySlug, ?User $unreadForUser, int $page, int $limit, ?int $sourceId = null, ?User $bookmarkedForUser = null, ?int $sentimentSlider = null, ?User $mutedFor = null): array
    {
        $qb = $this->createQueryBuilder('a')
            ->addSelect('sc')
            ->leftJoin('a.category', 'c')
            ->leftJoin('a.source', 's')
            ->leftJoin('a.cluster', 'sc')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit);

        // One card per story; a source's own list and the bookmarks show every article
        $oneCardPerStory = $sourceId === null && ! $bookmarkedForUser instanceof User;
        $stories = $this->applySentimentOrdering($qb, $sentimentSlider, StoryFilter::none(), $oneCardPerStory);

        if ($categorySlug !== null && $categorySlug !== '') {
            $qb->andWhere('c.slug = :cat')->setParameter('cat', $categorySlug);
            $stories = $stories->inCategory('cat');
        }

        if ($sourceId !== null) {
            $qb->andWhere('s.id = :sourceId')->setParameter('sourceId', $sourceId);
        }

        if ($unreadForUser instanceof User) {
            $sub = $this->getEntityManager()
                ->getRepository(UserArticleRead::class)
                ->createQueryBuilder('r2')
                ->select('1')
                ->where('r2.article = a')
                ->andWhere('r2.user = :currentUser')
                ->getDQL();

            $qb->andWhere($qb->expr()->not($qb->expr()->exists($sub)))
                ->setParameter('currentUser', $unreadForUser);
            $stories = $stories->unreadFor('currentUser');
        }

        if ($bookmarkedForUser instanceof User) {
            $bookmarkSub = $this->getEntityManager()
                ->getRepository(UserArticleBookmark::class)
                ->createQueryBuilder('b2')
                ->select('1')
                ->where('b2.article = a')
                ->andWhere('b2.user = :bookmarkUser')
                ->getDQL();

            $qb->andWhere($qb->expr()->exists($bookmarkSub))
                ->setParameter('bookmarkUser', $bookmarkedForUser);
        }

        if ($mutedFor instanceof User) {
            $this->excludeMuted($qb, $mutedFor);
            $stories = $stories->notMutedFor('muteUser');
        }

        if ($oneCardPerStory) {
            $qb->andWhere(StoryClusterCondition::representative('a', $stories));
        }

        /** @var list<Article> */
        return $qb->getQuery()->getResult();
    }

    public function countSince(\DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.fetchedAt >= :since')
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findWithoutTranslations(int $limit): array
    {
        /** @var list<Article> */
        return $this->createQueryBuilder('a')
            ->where('a.translations IS NULL')
            ->andWhere('a.enrichmentMethod = :method')
            ->setParameter('method', 'ai')
            ->orderBy('a.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function save(Article $article, bool $flush = false): void
    {
        $this->getEntityManager()->persist($article);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findExpiredIds(\DateTimeImmutable $cutoff, int $limit): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT a.id FROM article a
             WHERE a.fetched_at < :cutoff
               AND NOT EXISTS (SELECT 1 FROM user_article_bookmark b WHERE b.article_id = a.id)
             ORDER BY a.id ASC
             LIMIT :limit',
            [
                'cutoff' => $cutoff->format('Y-m-d H:i:s'),
                'limit' => $limit,
            ],
            [
                'limit' => ParameterType::INTEGER,
            ],
        );

        $ids = [];
        foreach ($rows as $row) {
            if (is_numeric($row)) {
                $ids[] = (int) $row;
            }
        }

        return $ids;
    }

    public function deleteByIds(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $this->getEntityManager()->getConnection()->transactional(static function (Connection $connection) use ($ids): void {
            $params = [
                'ids' => $ids,
            ];
            $types = [
                'ids' => ArrayParameterType::INTEGER,
            ];

            // No ON DELETE rule on these foreign keys, so the dependent rows go first
            $connection->executeStatement('DELETE FROM user_article_read WHERE article_id IN (:ids)', $params, $types);
            $connection->executeStatement('DELETE FROM notification_log WHERE article_id IN (:ids)', $params, $types);
            $connection->executeStatement('DELETE FROM article WHERE id IN (:ids)', $params, $types);
        });
    }

    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }

    public function getPipelineStats(\DateTimeImmutable $failedSince): array
    {
        $conn = $this->getEntityManager()->getConnection();

        /** @var array{pending_fulltext: int|string, pending_enrichment: int|string, failed_fulltext: int|string}|false $result */
        $result = $conn->executeQuery("
            SELECT
                COUNT(*) FILTER (WHERE full_text_status = 'pending') AS pending_fulltext,
                COUNT(*) FILTER (WHERE enrichment_status = 'pending') AS pending_enrichment,
                COUNT(*) FILTER (WHERE full_text_status = 'failed' AND fetched_at >= :failedSince) AS failed_fulltext
            FROM article
        ", [
            'failedSince' => $failedSince,
        ], [
            'failedSince' => Types::DATETIME_IMMUTABLE,
        ])->fetchAssociative();

        if ($result === false) {
            return [
                'pending_fulltext' => 0,
                'pending_enrichment' => 0,
                'failed_fulltext' => 0,
            ];
        }

        return [
            'pending_fulltext' => (int) $result['pending_fulltext'],
            'pending_enrichment' => (int) $result['pending_enrichment'],
            'failed_fulltext' => (int) $result['failed_fulltext'],
        ];
    }

    public function isConnectionHealthy(): bool
    {
        return $this->getEntityManager()->isOpen();
    }

    public function clear(): void
    {
        $this->getEntityManager()->clear();
    }

    public function getFullTextStats(): array
    {
        $conn = $this->getEntityManager()->getConnection();

        /** @var array{total: int|string, fetched: int|string, failed: int|string, pending: int|string, skipped: int|string, no_status: int|string}|false $result */
        $result = $conn->executeQuery("
            SELECT
                COUNT(*) AS total,
                COUNT(*) FILTER (WHERE full_text_status = 'fetched') AS fetched,
                COUNT(*) FILTER (WHERE full_text_status = 'failed') AS failed,
                COUNT(*) FILTER (WHERE full_text_status = 'pending') AS pending,
                COUNT(*) FILTER (WHERE full_text_status = 'skipped') AS skipped,
                COUNT(*) FILTER (WHERE full_text_status IS NULL) AS no_status
            FROM article
        ")->fetchAssociative();

        if ($result === false) {
            return [
                'total' => 0,
                'fetched' => 0,
                'failed' => 0,
                'pending' => 0,
                'skipped' => 0,
                'no_status' => 0,
            ];
        }

        return [
            'total' => (int) $result['total'],
            'fetched' => (int) $result['fetched'],
            'failed' => (int) $result['failed'],
            'pending' => (int) $result['pending'],
            'skipped' => (int) $result['skipped'],
            'no_status' => (int) $result['no_status'],
        ];
    }

    public function getEnrichmentThroughput(\DateTimeImmutable $now, int $hours): EnrichmentThroughput
    {
        /** @var list<array{fetchedAt: \DateTimeImmutable, enrichedAt: \DateTimeImmutable, enrichmentMethod: ?EnrichmentMethod}> $timings */
        $timings = $this->createQueryBuilder('a')
            ->select('a.fetchedAt', 'a.enrichedAt', 'a.enrichmentMethod')
            ->where('a.enrichedAt > :since')
            ->andWhere('a.enrichedAt <= :now')
            ->setParameter('since', $now->modify(\sprintf('-%d hours', $hours)))
            ->setParameter('now', $now)
            ->getQuery()
            ->toIterable(hydrationMode: AbstractQuery::HYDRATE_ARRAY);

        return EnrichmentThroughput::fromTimings($hours, $timings);
    }

    public function getEnrichmentStats(): array
    {
        $conn = $this->getEntityManager()->getConnection();

        /** @var array{total: int|string, ai: int|string, rule_based: int|string, pending: int|string, complete: int|string, no_method: int|string}|false $result */
        $result = $conn->executeQuery("
            SELECT
                COUNT(*) AS total,
                COUNT(*) FILTER (WHERE enrichment_method = 'ai') AS ai,
                COUNT(*) FILTER (WHERE enrichment_method = 'rule_based') AS rule_based,
                COUNT(*) FILTER (WHERE enrichment_status = 'pending') AS pending,
                COUNT(*) FILTER (WHERE enrichment_status = 'complete') AS complete,
                COUNT(*) FILTER (WHERE enrichment_method IS NULL) AS no_method
            FROM article
        ")->fetchAssociative();

        if ($result === false) {
            return [
                'total' => 0,
                'ai' => 0,
                'rule_based' => 0,
                'pending' => 0,
                'complete' => 0,
                'no_method' => 0,
            ];
        }

        return [
            'total' => (int) $result['total'],
            'ai' => (int) $result['ai'],
            'rule_based' => (int) $result['rule_based'],
            'pending' => (int) $result['pending'],
            'complete' => (int) $result['complete'],
            'no_method' => (int) $result['no_method'],
        ];
    }

    public function findIdsNeedingEmbedding(string $model, int $limit, ?\DateTimeImmutable $requestedBefore = null): array
    {
        $qb = $this->createQueryBuilder('a')
            ->select('a.id')
            ->where('a.embedding IS NULL OR a.embeddingModel IS NULL OR a.embeddingModel <> :model')
            ->setParameter('model', $model)
            ->orderBy('a.fetchedAt', 'DESC')
            ->addOrderBy('a.id', 'DESC')
            ->setMaxResults($limit);

        if ($requestedBefore instanceof \DateTimeImmutable) {
            $qb->andWhere('a.embeddingRequestedAt IS NULL OR a.embeddingRequestedAt < :requestedBefore')
                ->setParameter('requestedBefore', $requestedBefore);
        }

        /** @var list<int> */
        return $qb->getQuery()->getSingleColumnResult();
    }

    public function markEmbeddingRequested(array $ids, \DateTimeImmutable $requestedAt): void
    {
        $this->markRequested('embeddingRequestedAt', $ids, $requestedAt);
    }

    public function markSentimentRequested(array $ids, \DateTimeImmutable $requestedAt): void
    {
        $this->markRequested('sentimentRequestedAt', $ids, $requestedAt);
    }

    public function findWithoutSentiment(int $limit): array
    {
        /** @var list<Article> */
        return $this->createQueryBuilder('a')
            ->where('a.sentimentScore IS NULL')
            ->orderBy('a.publishedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findIdsWithoutSentiment(int $limit): array
    {
        /** @var list<int> */
        return $this->createQueryBuilder('a')
            ->select('a.id')
            ->where('a.sentimentScore IS NULL')
            ->andWhere('a.sentimentRequestedAt IS NULL')
            ->orderBy('a.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult();
    }

    public function getEmbeddingStats(string $model): array
    {
        $conn = $this->getEntityManager()->getConnection();

        /** @var array{total: int|string, with_embedding: int|string, outdated: int|string, without_embedding: int|string}|false $result */
        $result = $conn->executeQuery('
            SELECT
                COUNT(*) AS total,
                COUNT(*) FILTER (WHERE embedding IS NOT NULL AND embedding_model = :model) AS with_embedding,
                COUNT(*) FILTER (WHERE embedding IS NOT NULL AND embedding_model IS DISTINCT FROM :model) AS outdated,
                COUNT(*) FILTER (WHERE embedding IS NULL) AS without_embedding
            FROM article
        ', [
            'model' => $model,
        ])->fetchAssociative();

        if ($result === false) {
            return [
                'total' => 0,
                'with_embedding' => 0,
                'outdated' => 0,
                'without_embedding' => 0,
            ];
        }

        return [
            'total' => (int) $result['total'],
            'with_embedding' => (int) $result['with_embedding'],
            'outdated' => (int) $result['outdated'],
            'without_embedding' => (int) $result['without_embedding'],
        ];
    }

    public function getSentimentDistribution(\DateTimeImmutable $since): array
    {
        $conn = $this->getEntityManager()->getConnection();

        /** @var array{average: string|null, positive: int|string, neutral: int|string, negative: int|string}|false $result */
        $result = $conn->executeQuery('
            SELECT
                AVG(sentiment_score) AS average,
                COUNT(*) FILTER (WHERE sentiment_score > 0.2) AS positive,
                COUNT(*) FILTER (WHERE sentiment_score BETWEEN -0.2 AND 0.2) AS neutral,
                COUNT(*) FILTER (WHERE sentiment_score < -0.2) AS negative
            FROM article
            WHERE sentiment_score IS NOT NULL AND fetched_at >= :since
        ', [
            'since' => $since->format('Y-m-d H:i:s'),
        ])->fetchAssociative();

        if ($result === false) {
            return [
                'average' => 0.0,
                'positive' => 0,
                'neutral' => 0,
                'negative' => 0,
            ];
        }

        return [
            'average' => round((float) ($result['average'] ?? 0.0), 3),
            'positive' => (int) $result['positive'],
            'neutral' => (int) $result['neutral'],
            'negative' => (int) $result['negative'],
        ];
    }

    public function getSentimentStats(): array
    {
        $conn = $this->getEntityManager()->getConnection();

        /** @var array{total: int|string, scored: int|string, unscored: int|string, waiting: int|string}|false $result */
        $result = $conn->executeQuery('
            SELECT
                COUNT(*) AS total,
                COUNT(*) FILTER (WHERE sentiment_score IS NOT NULL) AS scored,
                COUNT(*) FILTER (WHERE sentiment_score IS NULL) AS unscored,
                COUNT(*) FILTER (WHERE sentiment_score IS NULL AND sentiment_requested_at IS NULL) AS waiting
            FROM article
        ')->fetchAssociative();

        if ($result === false) {
            return [
                'total' => 0,
                'scored' => 0,
                'unscored' => 0,
                'waiting' => 0,
            ];
        }

        return [
            'total' => (int) $result['total'],
            'scored' => (int) $result['scored'],
            'unscored' => (int) $result['unscored'],
            'waiting' => (int) $result['waiting'],
        ];
    }

    /**
     * A bulk update: no entity listener runs, so it does not queue another embedding job.
     *
     * @param list<int> $ids
     */
    private function markRequested(string $field, array $ids, \DateTimeImmutable $requestedAt): void
    {
        if ($ids === []) {
            return;
        }

        $this->getEntityManager()->createQueryBuilder()
            ->update(Article::class, 'a')
            ->set('a.' . $field, ':requestedAt')
            ->where('a.id IN (:ids)')
            ->setParameter('requestedAt', $requestedAt, Types::DATETIME_IMMUTABLE)
            ->setParameter('ids', $ids, ArrayParameterType::INTEGER)
            ->getQuery()
            ->execute();
    }

    /**
     * Returns $stories with the sentiment filter, when the slider sets one. Newest first (no slider), a story's card
     * sorts by the time a new source lifted it (StoryLift) when that is later than its own; the slider's order is
     * unchanged. The id breaks ties, so pages do not overlap.
     */
    private function applySentimentOrdering(QueryBuilder $qb, ?int $sentimentSlider, StoryFilter $stories, bool $oneCardPerStory): StoryFilter
    {
        if ($sentimentSlider === null || $sentimentSlider === 0) {
            $qb->addSelect(($oneCardPerStory ? self::LISTED_AT : self::REPORTED_AT) . ' AS HIDDEN listedAt')
                ->orderBy('listedAt', 'DESC')
                ->addOrderBy('a.score', 'DESC')
                ->addOrderBy('a.id', 'DESC');

            return $stories;
        }

        $sliderFactor = $sentimentSlider / 10.0;

        // At ±6-10: filter out opposite sentiment articles (null sentiment always included)
        if (abs($sentimentSlider) >= 6) {
            if ($sentimentSlider > 0) {
                $qb->andWhere('a.sentimentScore IS NULL OR a.sentimentScore >= :sentimentThreshold')
                    ->setParameter('sentimentThreshold', -0.3);
                $stories = $stories->sentimentAtLeast('sentimentThreshold');
            } else {
                $qb->andWhere('a.sentimentScore IS NULL OR a.sentimentScore <= :sentimentThreshold')
                    ->setParameter('sentimentThreshold', 0.3);
                $stories = $stories->sentimentAtMost('sentimentThreshold');
            }
        }

        // Boost matching sentiment via ORDER BY: sentiment_boost = COALESCE(sentiment_score, 0) * sliderFactor
        $qb->addSelect('(COALESCE(a.sentimentScore, 0) * :sliderFactor) AS HIDDEN sentimentBoost')
            ->setParameter('sliderFactor', $sliderFactor)
            ->orderBy('sentimentBoost', 'DESC')
            ->addOrderBy('CASE WHEN a.publishedAt IS NOT NULL THEN a.publishedAt ELSE a.fetchedAt END', 'DESC')
            ->addOrderBy('a.score', 'DESC')
            ->addOrderBy('a.id', 'DESC');

        return $stories;
    }

    private function excludeMuted(QueryBuilder $qb, ?User $mutedFor): void
    {
        if ($mutedFor instanceof User) {
            $qb->andWhere(MuteRuleRepository::notMutedCondition('a', 'muteUser'))
                ->setParameter('muteUser', $mutedFor);
        }
    }
}
