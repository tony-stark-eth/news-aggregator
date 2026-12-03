<?php

declare(strict_types=1);

namespace App\Article\Repository;

use App\Article\Cluster\CoverageCriteria;
use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryLead;
use App\Article\Cluster\StoryLift;
use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Plain DQL throughout, so the standalone app (SQLite) runs the same queries. Members change through bulk updates,
 * which skip the entity listeners on purpose: clustering changes no field the search index or the embedding jobs read.
 *
 * @extends ServiceEntityRepository<StoryCluster>
 */
final class StoryClusterRepository extends ServiceEntityRepository implements StoryClusterRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StoryCluster::class);
    }

    public function findById(int $id): ?StoryCluster
    {
        return $this->find($id);
    }

    public function findByArticle(int $articleId): ?StoryCluster
    {
        /** @var StoryCluster|null */
        return $this->createQueryBuilder('c')
            ->where(\sprintf('c.id = (SELECT IDENTITY(a.cluster) FROM %s a WHERE a.id = :article)', Article::class))
            ->setParameter('article', $articleId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findMemberIds(int $clusterId): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->getEntityManager()->createQueryBuilder()
            ->select('a.id')
            ->from(Article::class, 'a')
            ->where('a.cluster = :cluster')
            ->setParameter('cluster', $clusterId)
            ->orderBy('a.id', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(intval(...), $ids);
    }

    public function findMembers(int $clusterId): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->storyArticleQuery()
            ->where('a.cluster = :cluster')
            ->setParameter('cluster', $clusterId)
            ->orderBy('a.id', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_map($this->storyArticle(...), $rows);
    }

    public function findStoryArticles(\DateTimeImmutable $since, int $limit): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->storyArticleQuery()
            ->where('a.publishedAt >= :since OR (a.publishedAt IS NULL AND a.fetchedAt >= :since)')
            ->setParameter('since', $since, Types::DATETIME_IMMUTABLE)
            ->orderBy('a.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return array_map($this->storyArticle(...), $rows);
    }

    public function findLead(int $clusterId): ?StoryLead
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->storyArticleQuery()
            ->addSelect('c.firstSeenAt')
            ->join('a.cluster', 'c')
            ->where('c.id = :cluster')
            ->setParameter('cluster', $clusterId)
            ->orderBy('a.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getArrayResult();
        if ($rows === []) {
            return null;
        }

        /** @var \DateTimeImmutable $firstSeenAt */
        $firstSeenAt = $rows[0]['firstSeenAt'];

        return new StoryLead($firstSeenAt, $this->storyArticle($rows[0]));
    }

    public function save(StoryCluster $cluster): void
    {
        $this->getEntityManager()->persist($cluster);
        $this->getEntityManager()->flush();
    }

    public function attach(StoryCluster $cluster, array $articleIds): void
    {
        $this->getEntityManager()->createQueryBuilder()
            ->update(Article::class, 'a')
            ->set('a.cluster', ':cluster')
            ->where('a.id IN (:ids)')
            ->setParameter('cluster', $cluster->getId())
            ->setParameter('ids', $articleIds, ArrayParameterType::INTEGER)
            ->getQuery()
            ->execute();

        $this->recount($cluster);
        $this->relift($cluster);
    }

    public function detach(StoryCluster $cluster, int $articleId): bool
    {
        $this->getEntityManager()->createQueryBuilder()
            ->update(Article::class, 'a')
            ->set('a.cluster', 'NULL')
            ->where('a.id = :id')
            ->andWhere('a.cluster = :cluster')
            ->setParameter('id', $articleId)
            ->setParameter('cluster', $cluster->getId())
            ->getQuery()
            ->execute();

        $members = $this->findMembers((int) $cluster->getId());
        if (\count($members) < 2) {
            $this->dissolve($cluster);

            return false;
        }

        $seenAt = array_map(static fn (StoryArticle $member): \DateTimeImmutable => $member->seenAt, $members);
        $cluster->respan(min($seenAt), max($seenAt));
        $this->recount($cluster);
        $this->relift($cluster);

        return true;
    }

    public function relift(StoryCluster $cluster): void
    {
        $cluster->liftTo(StoryLift::liftedAt($cluster->getFirstSeenAt(), $this->findMembers((int) $cluster->getId())));
        $this->getEntityManager()->flush();
    }

    public function merge(StoryCluster $from, StoryCluster $into): void
    {
        $this->getEntityManager()->createQueryBuilder()
            ->update(Article::class, 'a')
            ->set('a.cluster', ':into')
            ->where('a.cluster = :from')
            ->setParameter('into', $into->getId())
            ->setParameter('from', $from->getId())
            ->getQuery()
            ->execute();

        $into->recordSeen($from->getFirstSeenAt());
        $into->recordSeen($from->getLastSeenAt());
        $this->getEntityManager()->remove($from);
        $this->getEntityManager()->flush();
    }

    public function pruneAfterArticleRemoval(): int
    {
        $em = $this->getEntityManager();
        $em->createQuery(\sprintf(
            'UPDATE %1$s c SET c.articleCount = (SELECT COUNT(a.id) FROM %2$s a WHERE a.cluster = c),'
            . ' c.sourceCount = (SELECT COUNT(DISTINCT a2.source) FROM %2$s a2 WHERE a2.cluster = c)',
            StoryCluster::class,
            Article::class,
        ))->execute();

        $em->createQuery(\sprintf(
            'UPDATE %1$s a SET a.cluster = NULL WHERE a.cluster IN (SELECT c.id FROM %2$s c WHERE c.articleCount < 2)',
            Article::class,
            StoryCluster::class,
        ))->execute();

        $deleted = $em->createQuery(\sprintf('DELETE FROM %s c WHERE c.articleCount < 2', StoryCluster::class))->execute();

        return \is_int($deleted) ? $deleted : 0;
    }

    public function findCoverageCandidates(CoverageCriteria $criteria, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }

        /** @var list<int|string> $ids */
        $ids = $this->createQueryBuilder('c')
            ->select('c.id')
            // A portable "NULLS FIRST": PostgreSQL sorts NULL last, SQLite first
            ->addSelect('CASE WHEN c.coverageRequestedAt IS NULL THEN 0 ELSE 1 END AS HIDDEN requestedBefore')
            ->where('c.sourceCount >= :minSources')
            ->andWhere('c.lastSeenAt >= :seenSince')
            ->andWhere('c.coverageRuns < :maxRuns')
            ->andWhere('c.coverageSourceCount IS NULL OR c.sourceCount >= c.coverageSourceCount + :newSources')
            ->andWhere('c.coverageRequestedAt IS NULL OR c.coverageRequestedAt < :requestedBefore')
            ->setParameter('minSources', CoverageCriteria::MIN_SOURCES)
            ->setParameter('seenSince', $criteria->seenSince, Types::DATETIME_IMMUTABLE)
            ->setParameter('maxRuns', CoverageCriteria::MAX_RUNS)
            ->setParameter('newSources', CoverageCriteria::NEW_SOURCES_FOR_UPDATE)
            ->setParameter('requestedBefore', $criteria->requestedBefore, Types::DATETIME_IMMUTABLE)
            ->orderBy('requestedBefore', 'ASC')
            ->addOrderBy('c.sourceCount', 'DESC')
            ->addOrderBy('c.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(intval(...), $ids);
    }

    public function markCoverageRequested(array $clusterIds, \DateTimeImmutable $requestedAt): void
    {
        if ($clusterIds === []) {
            return;
        }

        $this->getEntityManager()->createQueryBuilder()
            ->update(StoryCluster::class, 'c')
            ->set('c.coverageRequestedAt', ':requestedAt')
            ->where('c.id IN (:ids)')
            ->setParameter('requestedAt', $requestedAt, Types::DATETIME_IMMUTABLE)
            ->setParameter('ids', $clusterIds, ArrayParameterType::INTEGER)
            ->getQuery()
            ->execute();
    }

    private function recount(StoryCluster $cluster): void
    {
        /** @var array{articles: int|string, sources: int|string} $counts */
        $counts = $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(a.id) AS articles', 'COUNT(DISTINCT a.source) AS sources')
            ->from(Article::class, 'a')
            ->where('a.cluster = :cluster')
            ->setParameter('cluster', $cluster->getId())
            ->getQuery()
            ->getSingleResult();

        $cluster->updateCounts((int) $counts['articles'], (int) $counts['sources']);
    }

    /**
     * The single-story form of pruneAfterArticleRemoval(): the last member leaves and the story is deleted.
     */
    private function dissolve(StoryCluster $cluster): void
    {
        $this->getEntityManager()->createQueryBuilder()
            ->update(Article::class, 'a')
            ->set('a.cluster', 'NULL')
            ->where('a.cluster = :cluster')
            ->setParameter('cluster', $cluster->getId())
            ->getQuery()
            ->execute();

        $this->getEntityManager()->remove($cluster);
        $this->getEntityManager()->flush();
    }

    private function storyArticleQuery(): QueryBuilder
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select('a.id', 'COALESCE(a.titleOriginal, a.title) AS title', 'a.keywords', 'a.fingerprint')
            ->addSelect('IDENTITY(a.source) AS sourceId', 'IDENTITY(a.cluster) AS clusterId', 'a.publishedAt', 'a.fetchedAt')
            ->from(Article::class, 'a');
    }

    /**
     * @param array<string, mixed> $row
     */
    private function storyArticle(array $row): StoryArticle
    {
        /** @var array{id: int, title: string, keywords: ?array<mixed>, fingerprint: ?string, sourceId: int|string, clusterId: int|string|null, publishedAt: ?\DateTimeImmutable, fetchedAt: \DateTimeImmutable} $row */
        return new StoryArticle(
            $row['id'],
            (int) $row['sourceId'],
            $row['title'],
            array_values(array_filter($row['keywords'] ?? [], \is_string(...))),
            $row['fingerprint'],
            $row['publishedAt'] ?? $row['fetchedAt'],
            $row['clusterId'] === null ? null : (int) $row['clusterId'],
        );
    }
}
