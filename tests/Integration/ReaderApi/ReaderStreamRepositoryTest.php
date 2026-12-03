<?php

declare(strict_types=1);

namespace App\Tests\Integration\ReaderApi;

use App\Article\Entity\Article;
use App\ReaderApi\GoogleReader\RawParameters;
use App\ReaderApi\GoogleReader\StreamQuery;
use App\ReaderApi\Repository\ReaderStreamRepository;
use App\ReaderApi\Repository\ReaderStreamRepositoryInterface;
use App\ReaderApi\ValueObject\ItemRef;
use App\ReaderApi\ValueObject\UnreadCount;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(ReaderStreamRepository::class)]
final class ReaderStreamRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private ReaderStreamRepositoryInterface $repository;

    private User $user;

    private User $otherUser;

    private Source $techSource;

    private Source $otherTechSource;

    private Source $sportSource;

    /**
     * @var array<string, Article>
     */
    private array $articles = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = self::getContainer()->get(ReaderStreamRepositoryInterface::class);
        $this->em->getConnection()->beginTransaction();

        $this->user = new User('greader-repo@example.com', 'x');
        $this->otherUser = new User('greader-repo-other@example.com', 'x');
        $tech = new Category('GReader Tech', 'greader-tech', 10, '#3B82F6');
        $sport = new Category('GReader Sport', 'greader-sport', 10, '#22C55E');
        $now = new \DateTimeImmutable('2026-12-03 09:00:00');
        $this->techSource = new Source('GReader Tech Feed', 'https://example.com/greader-tech.xml', $tech, $now);
        $this->otherTechSource = new Source('GReader Tech Two', 'https://example.com/greader-tech-2.xml', $tech, $now);
        $this->sportSource = new Source('GReader Sport Feed', 'https://example.com/greader-sport.xml', $sport, $now);
        foreach ([$this->user, $this->otherUser, $tech, $sport, $this->techSource, $this->otherTechSource, $this->sportSource] as $entity) {
            $this->em->persist($entity);
        }

        foreach ([
            ['Chip news', $this->techSource, '06:00'],
            ['Election night', $this->techSource, '07:00'],
            ['Server outage', $this->otherTechSource, '08:00'],
            ['Match report', $this->sportSource, '09:00'],
            ['Late chip news', $this->techSource, '10:00'],
        ] as [$title, $source, $time]) {
            $article = new Article($title, 'https://example.com/greader-repo/' . md5($title), $source, new \DateTimeImmutable('2026-12-03 ' . $time));
            $this->em->persist($article);
            $this->em->flush();
            $this->articles[$title] = $article;
        }
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheReadingListIsNewestFirstAndPagesByTheLastId(): void
    {
        self::assertSame(['Late chip news', 'Match report'], $this->titles($this->repository->findArticles($this->user, $this->query('user/-/state/com.google/reading-list'), 2)));
        self::assertSame(
            ['Server outage', 'Election night'],
            $this->titles($this->repository->findArticles($this->user, $this->query('user/-/state/com.google/reading-list', 'c=' . dechex($this->id('Match report'))), 2)),
        );
    }

    public function testOldestFirstPagesUpwards(): void
    {
        $label = 'user/-/label/GReader Tech';

        self::assertSame(['Chip news', 'Election night'], $this->titles($this->repository->findArticles($this->user, $this->query($label, 'r=o'), 2)));
        self::assertSame(
            ['Server outage', 'Late chip news'],
            $this->titles($this->repository->findArticles($this->user, $this->query($label, 'r=o&c=' . dechex($this->id('Election night'))), 5)),
        );
    }

    public function testFeedAndLabelStreams(): void
    {
        self::assertSame(['Late chip news', 'Election night', 'Chip news'], $this->titles($this->repository->findArticles($this->user, $this->query('feed/' . (int) $this->techSource->getId()), 10)));
        self::assertSame(['Late chip news', 'Server outage', 'Election night', 'Chip news'], $this->titles($this->repository->findArticles($this->user, $this->query('user/-/label/GReader Tech'), 10)));
        self::assertSame(['Match report'], $this->titles($this->repository->findArticles($this->user, $this->query('user/' . (int) $this->user->getId() . '/label/GReader Sport'), 10)));
        self::assertSame([], $this->repository->findArticles($this->user, $this->query('user/-/label/GReader Nothing'), 10));
    }

    public function testReadAndStarredAreTheUsersOwn(): void
    {
        $now = new \DateTimeImmutable('2026-12-03 12:00:00');
        $this->em->persist(new UserArticleRead($this->user, $this->articles['Election night'], $now));
        $this->em->persist(new UserArticleRead($this->user, $this->articles['Match report'], $now));
        $this->em->persist(new UserArticleRead($this->otherUser, $this->articles['Chip news'], $now));
        $this->em->persist(new UserArticleBookmark($this->user, $this->articles['Chip news'], $now));
        $this->em->persist(new UserArticleBookmark($this->user, $this->articles['Match report'], $now));
        $this->em->persist(new UserArticleBookmark($this->otherUser, $this->articles['Server outage'], $now));
        $this->em->flush();

        self::assertSame(['Late chip news', 'Server outage', 'Chip news'], $this->tech('xt=user/-/state/com.google/read'));
        self::assertSame(['Chip news'], $this->tech('it=user/-/state/com.google/starred'));
        self::assertSame(['Chip news'], $this->tech('xt=user/-/state/com.google/read&it=user/-/state/com.google/starred'));
        self::assertSame(['Server outage'], $this->tech('xt=user/-/state/com.google/read&xt=feed/' . (int) $this->techSource->getId()));
        self::assertSame([], $this->tech('xt=user/-/state/com.google/reading-list'));
        self::assertSame(['Match report', 'Chip news'], $this->titles($this->repository->findArticles($this->user, $this->query('user/-/state/com.google/starred'), 2)));
        self::assertSame(['Match report', 'Election night'], $this->titles($this->repository->findArticles($this->user, $this->query('user/-/state/com.google/read'), 2)));
        self::assertSame(['Server outage'], $this->titles($this->repository->findArticles($this->otherUser, $this->query('user/-/state/com.google/starred'), 1)));
    }

    public function testOlderAndNewerThanIncludeTheBounds(): void
    {
        $seven = new \DateTimeImmutable('2026-12-03 07:00:00')->getTimestamp();
        $eight = new \DateTimeImmutable('2026-12-03 08:00:00')->getTimestamp();

        self::assertSame(['Election night', 'Chip news'], $this->tech('ot=' . $seven));
        self::assertSame(['Late chip news', 'Server outage', 'Election night'], $this->tech('nt=' . $seven));
        self::assertSame(['Server outage', 'Election night'], $this->tech('nt=' . $seven . '&ot=' . $eight));
    }

    public function testMuteRulesApply(): void
    {
        $this->em->persist(MuteRule::forKeyword($this->user, 'chip', new \DateTimeImmutable('2026-12-03')));
        $this->em->flush();

        self::assertSame(['Server outage', 'Election night'], $this->tech(''));
        self::assertSame(['Late chip news', 'Server outage', 'Election night', 'Chip news'], $this->titles($this->repository->findArticles($this->otherUser, $this->query('user/-/label/GReader Tech'), 10)));
    }

    public function testItemRefsCarryTheFetchTime(): void
    {
        $refs = $this->repository->findItemRefs($this->user, $this->query('feed/' . (int) $this->techSource->getId(), 'r=o'), 2);

        self::assertSame([$this->id('Chip news'), $this->id('Election night')], array_map(static fn (ItemRef $ref): int => $ref->id, $refs));
        self::assertSame(
            [new \DateTimeImmutable('2026-12-03 06:00:00')->getTimestamp(), new \DateTimeImmutable('2026-12-03 07:00:00')->getTimestamp()],
            array_map(static fn (ItemRef $ref): int => $ref->fetchedAt->getTimestamp(), $refs),
        );
    }

    public function testUnreadCountsPerSourceLeaveOutReadAndMutedArticles(): void
    {
        $now = new \DateTimeImmutable('2026-12-03 12:00:00');
        $this->em->persist(new UserArticleRead($this->user, $this->articles['Late chip news'], $now));
        $this->em->persist(new UserArticleRead($this->user, $this->articles['Match report'], $now));
        $this->em->persist(new UserArticleRead($this->otherUser, $this->articles['Server outage'], $now));
        $this->em->persist(MuteRule::forKeyword($this->user, 'outage', $now));
        $this->em->flush();

        $counts = $this->own($this->repository->countUnreadBySource($this->user));
        self::assertSame([
            (int) $this->techSource->getId() => 2,
        ], array_map(static fn (UnreadCount $count): int => $count->count, $counts));
        self::assertSame(new \DateTimeImmutable('2026-12-03 07:00:00')->getTimestamp(), $counts[(int) $this->techSource->getId()]->newest->getTimestamp());

        $other = $this->own($this->repository->countUnreadBySource($this->otherUser));
        self::assertSame([
            (int) $this->techSource->getId() => 3,
            (int) $this->sportSource->getId() => 1,
        ], array_map(static fn (UnreadCount $count): int => $count->count, $other));
        self::assertSame(new \DateTimeImmutable('2026-12-03 10:00:00')->getTimestamp(), $other[(int) $this->techSource->getId()]->newest->getTimestamp());
    }

    private function query(string $stream, string $parameters = ''): StreamQuery
    {
        return StreamQuery::fromParameters(RawParameters::parse($parameters), $stream, 1000);
    }

    /**
     * @return list<string>
     */
    private function tech(string $parameters): array
    {
        return $this->titles($this->repository->findArticles($this->user, $this->query('user/-/label/GReader Tech', $parameters), 10));
    }

    private function id(string $title): int
    {
        return (int) $this->articles[$title]->getId();
    }

    /**
     * @param list<UnreadCount> $counts
     *
     * @return array<int, UnreadCount>
     */
    private function own(array $counts): array
    {
        $own = [];
        foreach ($counts as $count) {
            if (\in_array($count->sourceId, [$this->techSource->getId(), $this->otherTechSource->getId(), $this->sportSource->getId()], true)) {
                $own[$count->sourceId] = $count;
            }
        }

        ksort($own);

        return $own;
    }

    /**
     * @param list<Article> $articles
     *
     * @return list<string>
     */
    private function titles(array $articles): array
    {
        return array_map(static fn (Article $article): string => $article->getTitle(), $articles);
    }
}
