<?php

declare(strict_types=1);

namespace App\User\Repository;

use App\User\Entity\MuteRule;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MuteRule>
 */
final class MuteRuleRepository extends ServiceEntityRepository implements MuteRuleRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MuteRule::class);
    }

    /**
     * DQL condition that keeps the articles (alias $articleAlias) no mute rule of the user in parameter
     * $userParameter hides. Plain DQL (LOWER, COALESCE, CONCAT, LIKE), so it runs on PostgreSQL and SQLite alike.
     */
    public static function notMutedCondition(string $articleAlias, string $userParameter): string
    {
        return 'NOT ' . self::mutedCondition($articleAlias, $userParameter);
    }

    /**
     * The opposite of notMutedCondition(): the articles that a rule of the user hides. MuteRule::matches() is the
     * same test in PHP.
     */
    public static function mutedCondition(string $articleAlias, string $userParameter): string
    {
        $rule = 'mr_' . $articleAlias;

        return \sprintf(
            'EXISTS (SELECT 1 FROM %1$s %2$s WHERE %2$s.user = :%3$s AND ('
            . 'IDENTITY(%2$s.source) = IDENTITY(%4$s.source)'
            . ' OR IDENTITY(%2$s.category) = IDENTITY(%4$s.category)'
            . " OR (%2\$s.keyword IS NOT NULL AND (LOWER(%4\$s.title) LIKE CONCAT('%%', %2\$s.keyword, '%%')"
            . " OR LOWER(COALESCE(%4\$s.summary, '')) LIKE CONCAT('%%', %2\$s.keyword, '%%')))))",
            MuteRule::class,
            $rule,
            $userParameter,
            $articleAlias,
        );
    }

    public function findByUser(User $user): array
    {
        /** @var list<MuteRule> */
        return $this->findBy([
            'user' => $user,
        ], [
            'createdAt' => 'DESC',
            'id' => 'DESC',
        ]);
    }

    public function findOneByIdAndUser(int $id, User $user): ?MuteRule
    {
        return $this->findOneBy([
            'id' => $id,
            'user' => $user,
        ]);
    }

    public function save(MuteRule $rule, bool $flush = false): void
    {
        $this->getEntityManager()->persist($rule);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(MuteRule $rule, bool $flush = false): void
    {
        $this->getEntityManager()->remove($rule);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
