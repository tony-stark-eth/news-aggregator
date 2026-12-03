<?php

declare(strict_types=1);

namespace App\User\Repository;

use App\User\Entity\ApiToken;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ApiToken>
 */
final class ApiTokenRepository extends ServiceEntityRepository implements ApiTokenRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ApiToken::class);
    }

    public function findByUser(User $user): array
    {
        /** @var list<ApiToken> */
        return $this->findBy([
            'user' => $user,
        ], [
            'createdAt' => 'DESC',
            'id' => 'DESC',
        ]);
    }

    public function findOneByIdAndUser(int $id, User $user): ?ApiToken
    {
        return $this->findOneBy([
            'id' => $id,
            'user' => $user,
        ]);
    }

    public function findOneByToken(#[\SensitiveParameter] string $token): ?ApiToken
    {
        return $this->findOneBy([
            'tokenHash' => ApiToken::hash($token),
        ]);
    }

    public function findOneByFeverKey(#[\SensitiveParameter] string $feverKey): ?ApiToken
    {
        return $this->findOneBy([
            'feverKey' => $feverKey,
        ]);
    }

    public function save(ApiToken $apiToken, bool $flush = false): void
    {
        $this->getEntityManager()->persist($apiToken);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(ApiToken $apiToken, bool $flush = false): void
    {
        $this->getEntityManager()->remove($apiToken);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
