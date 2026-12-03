<?php

declare(strict_types=1);

namespace App\ReaderApi\Repository;

use App\Article\Entity\Article;
use App\ReaderApi\ValueObject\ReadBefore;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use App\User\Repository\MuteRuleRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * DQL (plus one INSERT … SELECT), portable to the standalone app's SQLite.
 *
 * @extends ServiceEntityRepository<Article>
 */
final class ReaderArticleRepository extends ServiceEntityRepository implements ReaderArticleRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Article::class);
    }

    public function findAfter(User $user, int $sinceId, int $limit): array
    {
        /** @var list<Article> */
        return $this->visible($user)
            ->andWhere('a.id > :sinceId')
            ->setParameter('sinceId', $sinceId)
            ->orderBy('a.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findBefore(User $user, int $maxId, int $limit): array
    {
        $query = $this->visible($user)->orderBy('a.id', 'DESC')->setMaxResults($limit);
        if ($maxId > 0) {
            $query->andWhere('a.id < :maxId')->setParameter('maxId', $maxId);
        }

        /** @var list<Article> */
        return $query->getQuery()->getResult();
    }

    public function countVisible(User $user): int
    {
        return (int) $this->visible($user)->select('COUNT(a.id)')->getQuery()->getSingleScalarResult();
    }

    public function findUnreadIds(User $user): array
    {
        return $this->ids($this->visible($user)->andWhere(
            'NOT EXISTS (SELECT 1 FROM ' . UserArticleRead::class . ' r WHERE r.article = a AND r.user = :user)',
        ));
    }

    public function findSavedIds(User $user): array
    {
        return $this->ids($this->visible($user)->andWhere(
            'EXISTS (SELECT 1 FROM ' . UserArticleBookmark::class . ' b WHERE b.article = a AND b.user = :user)',
        ));
    }

    public function markReadBefore(User $user, ReadBefore $scope, \DateTimeImmutable $readAt): int
    {
        [$filter, $parameters] = $this->scope($scope);

        // One statement, like UserArticleReadRepository::markAllReadForUser() (#285)
        return (int) $this->getEntityManager()->getConnection()->executeStatement(
            'INSERT INTO user_article_read (read_at, user_id, article_id)
             SELECT :readAt, :userId, a.id FROM article a
             WHERE a.fetched_at <= :before' . $filter . '
             AND NOT EXISTS (SELECT 1 FROM user_article_read r WHERE r.user_id = :userId AND r.article_id = a.id)
             ON CONFLICT (user_id, article_id) DO NOTHING',
            [
                'readAt' => $readAt->format('Y-m-d H:i:s'),
                'userId' => $user->getId(),
                'before' => $scope->before->format('Y-m-d H:i:s'),
                ...$parameters,
            ],
        );
    }

    /**
     * @return array{string, array<string, int|string>} the SQL condition on article `a` and its parameter
     */
    private function scope(ReadBefore $scope): array
    {
        if ($scope->sourceId !== null) {
            return [' AND a.source_id = :scope', [
                'scope' => $scope->sourceId,
            ]];
        }

        if ($scope->categoryId !== null) {
            return [' AND a.source_id IN (SELECT s.id FROM source s WHERE s.category_id = :scope)', [
                'scope' => $scope->categoryId,
            ]];
        }

        if ($scope->categoryName !== null) {
            return [' AND a.source_id IN (SELECT s.id FROM source s JOIN category c ON c.id = s.category_id WHERE c.name = :scope)', [
                'scope' => $scope->categoryName,
            ]];
        }

        return ['', []];
    }

    private function visible(User $user): QueryBuilder
    {
        return $this->createQueryBuilder('a')
            ->where(MuteRuleRepository::notMutedCondition('a', 'user'))
            ->setParameter('user', $user);
    }

    /**
     * @return list<int>
     */
    private function ids(QueryBuilder $query): array
    {
        /** @var list<int|string> $ids */
        $ids = $query->select('a.id')->orderBy('a.id', 'ASC')->getQuery()->getSingleColumnResult();

        return array_map(intval(...), $ids);
    }
}
