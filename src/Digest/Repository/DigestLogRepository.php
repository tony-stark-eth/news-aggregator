<?php

declare(strict_types=1);

namespace App\Digest\Repository;

use App\Digest\Entity\DigestConfig;
use App\Digest\Entity\DigestLog;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DigestLog>
 */
final class DigestLogRepository extends ServiceEntityRepository implements DigestLogRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DigestLog::class);
    }

    public function findById(int $id): ?DigestLog
    {
        return $this->find($id);
    }

    /**
     * @return list<DigestLog>
     */
    public function findRecent(int $limit, ?bool $deliverySuccess = null): array
    {
        $qb = $this->createQueryBuilder('l')
            ->orderBy('l.generatedAt', 'DESC')
            ->setMaxResults($limit);

        if ($deliverySuccess !== null) {
            $qb->andWhere('l.deliverySuccess = :success')
                ->setParameter('success', $deliverySuccess);
        }

        /** @var list<DigestLog> */
        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<DigestLog>
     */
    public function findRecentForUser(User $user, int $limit, ?DigestConfig $config = null): array
    {
        $queryBuilder = $this->createQueryBuilder('l')
            ->addSelect('c')
            ->innerJoin('l.digestConfig', 'c')
            ->andWhere('c.user = :user')
            ->setParameter('user', $user);
        if ($config instanceof DigestConfig) {
            $queryBuilder->andWhere('l.digestConfig = :config')->setParameter('config', $config);
        }

        /** @var list<DigestLog> */
        return $queryBuilder
            ->orderBy('l.generatedAt', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function save(DigestLog $log, bool $flush = false): void
    {
        $this->getEntityManager()->persist($log);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }
}
