<?php

declare(strict_types=1);

namespace App\Shared\AI\Repository;

use App\Shared\AI\Entity\ModelCall;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ModelCall>
 */
final class ModelCallRepository extends ServiceEntityRepository implements ModelCallRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ModelCall::class);
    }

    public function add(ModelCall $call): void
    {
        // A plain insert: a flush here would also write the caller's pending changes (an article mid-enrichment)
        $this->getEntityManager()->getConnection()->insert('model_call', [
            'model' => $call->getModel(),
            'duration_ms' => $call->getDurationMs(),
            'succeeded' => $call->isSucceeded(),
            'called_at' => $call->getCalledAt(),
        ], [
            'succeeded' => Types::BOOLEAN,
            'called_at' => Types::DATETIME_IMMUTABLE,
        ]);
    }

    public function findSince(\DateTimeImmutable $since): array
    {
        // DQL with array hydration: portable to the standalone app's SQLite
        /** @var list<array{model: string, durationMs: int, succeeded: bool}> */
        return $this->createQueryBuilder('c')
            ->select('c.model', 'c.durationMs', 'c.succeeded')
            ->where('c.calledAt >= :since')
            ->setParameter('since', $since, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();
    }

    public function deleteBefore(\DateTimeImmutable $cutoff): int
    {
        $deleted = $this->createQueryBuilder('c')
            ->delete()
            ->where('c.calledAt < :cutoff')
            ->setParameter('cutoff', $cutoff, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();

        return \is_int($deleted) ? $deleted : 0;
    }
}
