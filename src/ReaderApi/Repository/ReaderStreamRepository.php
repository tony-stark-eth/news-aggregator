<?php

declare(strict_types=1);

namespace App\ReaderApi\Repository;

use App\Article\Entity\Article;
use App\ReaderApi\GoogleReader\StreamId;
use App\ReaderApi\GoogleReader\StreamQuery;
use App\ReaderApi\GoogleReader\StreamType;
use App\ReaderApi\ValueObject\ItemRef;
use App\ReaderApi\ValueObject\UnreadCount;
use App\Source\Entity\Source;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use App\User\Repository\MuteRuleRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * DQL only, portable to the standalone app's SQLite. A label is the category of the article's source, as in
 * `subscription/list`.
 *
 * @extends ServiceEntityRepository<Article>
 */
final class ReaderStreamRepository extends ServiceEntityRepository implements ReaderStreamRepositoryInterface
{
    private const string READ = 'EXISTS (SELECT 1 FROM ' . UserArticleRead::class . ' r%1$s WHERE r%1$s.article = a AND r%1$s.user = :user)';

    private const string STARRED = 'EXISTS (SELECT 1 FROM ' . UserArticleBookmark::class . ' b%1$s WHERE b%1$s.article = a AND b%1$s.user = :user)';

    private const string LABEL = 'EXISTS (SELECT 1 FROM ' . Source::class . ' s%1$s JOIN s%1$s.category c%1$s WHERE s%1$s.id = IDENTITY(a.source) AND c%1$s.name = :stream%1$s)';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Article::class);
    }

    public function findItemRefs(User $user, StreamQuery $query, int $limit): array
    {
        /** @var list<array{id: int, fetchedAt: \DateTimeImmutable}> $rows */
        $rows = $this->stream($user, $query, $limit)->select('a.id', 'a.fetchedAt')->getQuery()->getArrayResult();

        return array_map(static fn (array $row): ItemRef => new ItemRef($row['id'], $row['fetchedAt']), $rows);
    }

    public function findArticles(User $user, StreamQuery $query, int $limit): array
    {
        /** @var list<Article> */
        return $this->stream($user, $query, $limit)->getQuery()->getResult();
    }

    public function countUnreadBySource(User $user): array
    {
        /** @var list<array{sourceId: int|string, unread: int|string, newest: string}> $rows */
        $rows = $this->visible($user)
            ->select('IDENTITY(a.source) AS sourceId', 'COUNT(a.id) AS unread', 'MAX(a.fetchedAt) AS newest')
            ->andWhere('NOT ' . \sprintf(self::READ, 'u'))
            ->groupBy('a.source')
            ->orderBy('sourceId', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): UnreadCount => new UnreadCount(
            (int) $row['sourceId'],
            (int) $row['unread'],
            new \DateTimeImmutable($row['newest']),
        ), $rows);
    }

    private function stream(User $user, StreamQuery $query, int $limit): QueryBuilder
    {
        $builder = $this->visible($user)->orderBy('a.id', $query->oldestFirst ? 'ASC' : 'DESC')->setMaxResults($limit);
        $this->filter($builder, $query->stream, '0');
        foreach ($query->include as $index => $stream) {
            $this->filter($builder, $stream, 'i' . $index);
        }

        foreach ($query->exclude as $index => $stream) {
            $this->filter($builder, $stream, 'x' . $index, negate: true);
        }

        $this->window($builder, $query);

        return $builder;
    }

    private function filter(QueryBuilder $builder, StreamId $stream, string $key, bool $negate = false): void
    {
        $condition = match ($stream->type) {
            StreamType::ReadingList => 'a.id IS NOT NULL',
            StreamType::Read => \sprintf(self::READ, $key),
            StreamType::Starred => \sprintf(self::STARRED, $key),
            StreamType::Feed => 'IDENTITY(a.source) = :stream' . $key,
            StreamType::Label => \sprintf(self::LABEL, $key),
        };
        $builder->andWhere($negate ? 'NOT (' . $condition . ')' : $condition);
        if ($stream->type === StreamType::Feed || $stream->type === StreamType::Label) {
            $builder->setParameter('stream' . $key, $stream->feedId ?? $stream->label);
        }
    }

    private function window(QueryBuilder $builder, StreamQuery $query): void
    {
        if ($query->after !== null) {
            $builder->andWhere($query->oldestFirst ? 'a.id > :after' : 'a.id < :after')->setParameter('after', $query->after);
        }

        foreach ([
            'olderThan' => [$query->olderThan, '<='],
            'newerThan' => [$query->newerThan, '>='],
        ] as $name => [$timestamp, $operator]) {
            if ($timestamp !== null) {
                $builder->andWhere(\sprintf('a.fetchedAt %s :%s', $operator, $name))->setParameter($name, $this->time($timestamp), Types::DATETIME_IMMUTABLE);
            }
        }
    }

    private function time(int $timestamp): \DateTimeImmutable
    {
        return new \DateTimeImmutable('@' . $timestamp)->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }

    private function visible(User $user): QueryBuilder
    {
        return $this->createQueryBuilder('a')
            ->where(MuteRuleRepository::notMutedCondition('a', 'user'))
            ->setParameter('user', $user);
    }
}
