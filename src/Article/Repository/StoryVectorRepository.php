<?php

declare(strict_types=1);

namespace App\Article\Repository;

use App\Article\Cluster\RuleBasedStoryClusterer;
use App\Article\Cluster\StoryVector;
use App\Article\Cluster\StoryVectorArticle;
use App\Article\Entity\Article;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The DBAL query builder over plain columns, without a pgvector operator, so the standalone app (SQLite) runs the same
 * queries. A vector is 2048 numbers (20–40 KB of text) and a call reads about a thousand, so the candidates are
 * streamed row by row, and DBAL instead of DQL saves the ORM's hydration (measured: about a quarter of the call).
 *
 * @extends ServiceEntityRepository<Article>
 */
final class StoryVectorRepository extends ServiceEntityRepository implements StoryVectorRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Article::class);
    }

    public function findVectorArticle(int $articleId, string $model): ?StoryVectorArticle
    {
        $row = $this->vectorQuery()
            ->where('a.id = :id')
            ->andWhere('a.embedding_model = :model')
            ->setParameter('id', $articleId, ParameterType::INTEGER)
            ->setParameter('model', $model)
            ->executeQuery()
            ->fetchAssociative();

        return $row === false ? null : $this->vectorArticle($row, $model);
    }

    public function findMemberVectors(int $clusterId, string $model): array
    {
        $rows = $this->vectorQuery()
            ->where('a.cluster_id = :cluster')
            ->setParameter('cluster', $clusterId, ParameterType::INTEGER)
            ->orderBy('a.id', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(fn (array $row): StoryVectorArticle => $this->vectorArticle($row, $model), $rows);
    }

    public function findVectorCandidates(StoryVectorArticle $article, string $model): iterable
    {
        $window = \sprintf('%d seconds', RuleBasedStoryClusterer::WINDOW_SECONDS);
        $result = $this->vectorQuery()
            ->leftJoin('a', 'story_cluster', 'c', 'c.id = a.cluster_id')
            ->where('a.embedding_model = :model')
            ->andWhere('a.source_id <> :source')
            ->andWhere('a.published_at BETWEEN :from AND :to OR (a.published_at IS NULL AND a.fetched_at BETWEEN :from AND :to)')
            ->andWhere('c.id IS NULL OR c.first_seen_at >= :oldestStart')
            ->setParameter('model', $model)
            ->setParameter('source', $article->sourceId, ParameterType::INTEGER)
            ->setParameter('from', $article->seenAt->modify('-' . $window), Types::DATETIME_IMMUTABLE)
            ->setParameter('to', $article->seenAt->modify('+' . $window), Types::DATETIME_IMMUTABLE)
            ->setParameter('oldestStart', $article->seenAt->modify(\sprintf('-%d days', RuleBasedStoryClusterer::MAX_CLUSTER_AGE_DAYS)), Types::DATETIME_IMMUTABLE)
            ->executeQuery();

        return $this->candidates($result->iterateAssociative(), $model);
    }

    /**
     * Maps the rows one by one, so only the row at hand and its vector are in memory.
     *
     * @param \Traversable<int, array<string, mixed>> $rows
     *
     * @return \Generator<StoryVectorArticle>
     */
    private function candidates(\Traversable $rows, string $model): \Generator
    {
        foreach ($rows as $row) {
            yield $this->vectorArticle($row, $model);
        }
    }

    private function vectorQuery(): QueryBuilder
    {
        return $this->getEntityManager()->getConnection()->createQueryBuilder()
            ->select('a.id', 'a.source_id', 'a.cluster_id', 'a.fingerprint', 'a.published_at', 'a.fetched_at')
            ->addSelect('a.embedding', 'a.embedding_model')
            ->from('article', 'a');
    }

    /**
     * @param array<string, mixed> $row
     */
    private function vectorArticle(array $row, string $model): StoryVectorArticle
    {
        /** @var array{id: int|string, source_id: int|string, cluster_id: int|string|null, fingerprint: ?string, published_at: ?string, fetched_at: string, embedding: ?string, embedding_model: ?string} $row */
        $seenAt = $this->getEntityManager()->getConnection()->convertToPHPValue($row['published_at'] ?? $row['fetched_at'], Types::DATETIME_IMMUTABLE);
        \assert($seenAt instanceof \DateTimeImmutable);
        $vector = $row['embedding_model'] === $model ? $row['embedding'] : null;

        return new StoryVectorArticle(
            (int) $row['id'],
            (int) $row['source_id'],
            $row['fingerprint'],
            $seenAt,
            $row['cluster_id'] === null ? null : (int) $row['cluster_id'],
            $vector === null ? null : StoryVector::fromText($vector),
        );
    }
}
