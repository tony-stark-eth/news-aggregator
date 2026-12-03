<?php

declare(strict_types=1);

namespace App\Tests\Integration\ReaderApi;

use App\Article\Entity\Article;
use App\ReaderApi\Repository\ReaderArticleRepository;
use App\ReaderApi\Repository\ReaderArticleRepositoryInterface;
use App\ReaderApi\ValueObject\ReadBefore;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use App\User\Repository\UserArticleReadRepository;
use App\User\Repository\UserArticleReadRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Other tests and dev data may share the tables, so every assertion looks only at the articles created here, which
 * have the highest ids; everything is rolled back.
 */
#[CoversClass(ReaderArticleRepository::class)]
#[CoversClass(UserArticleReadRepository::class)]
final class ReaderArticleRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private ReaderArticleRepositoryInterface $repository;

    private User $user;

    private User $otherUser;

    private Category $tech;

    private Source $techSource;

    private Source $otherTechSource;

    private Source $sportSource;

    /**
     * @var array<string, Article> by title
     */
    private array $articles = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = self::getContainer()->get(ReaderArticleRepositoryInterface::class);
        $this->em->getConnection()->beginTransaction();

        $this->user = new User('fever-repo@example.com', 'x');
        $this->otherUser = new User('fever-repo-other@example.com', 'x');
        $this->tech = new Category('Fever Tech', 'fever-tech', 10, '#3B82F6');
        $sport = new Category('Fever Sport', 'fever-sport', 10, '#22C55E');
        $now = new \DateTimeImmutable('2026-12-03 09:00:00');
        $this->techSource = new Source('Fever Tech Feed', 'https://example.com/fever-tech.xml', $this->tech, $now);
        $this->otherTechSource = new Source('Fever Tech Two', 'https://example.com/fever-tech-2.xml', $this->tech, $now);
        $this->sportSource = new Source('Fever Sport Feed', 'https://example.com/fever-sport.xml', $sport, $now);
        foreach ([$this->user, $this->otherUser, $this->tech, $sport, $this->techSource, $this->otherTechSource, $this->sportSource] as $entity) {
            $this->em->persist($entity);
        }

        foreach ([
            ['Chip news', $this->techSource, '06:00'],
            ['Election night', $this->techSource, '07:00'],
            ['Server outage', $this->otherTechSource, '08:00'],
            ['Match report', $this->sportSource, '09:00'],
            ['Late chip news', $this->techSource, '10:00'],
        ] as [$title, $source, $time]) {
            $article = new Article($title, 'https://example.com/fever-repo/' . md5($title), $source, new \DateTimeImmutable('2026-12-03 ' . $time));
            $article->setCategory($source->getCategory());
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

    public function testSinceIdListsLaterArticlesLowestFirstUpToTheLimit(): void
    {
        $first = $this->id('Chip news');

        self::assertSame(['Election night', 'Server outage'], $this->titles($this->repository->findAfter($this->user, $first, 2)));
        self::assertSame(['Late chip news'], $this->titles($this->repository->findAfter($this->user, $this->id('Match report'), 50)));
        self::assertSame([], $this->repository->findAfter($this->user, $this->id('Late chip news'), 50));
    }

    public function testMaxIdListsEarlierArticlesHighestFirstAndZeroMeansNewest(): void
    {
        self::assertSame(['Late chip news', 'Match report'], $this->titles($this->repository->findBefore($this->user, 0, 2)));
        self::assertSame(['Server outage', 'Election night', 'Chip news'], \array_slice($this->titles($this->repository->findBefore($this->user, $this->id('Match report'), 3)), 0, 3));
    }

    public function testMutedArticlesAreLeftOutOfItemsCountAndIds(): void
    {
        $visible = $this->repository->countVisible($this->user);
        $this->em->persist(MuteRule::forKeyword($this->user, 'chip', new \DateTimeImmutable('2026-12-03')));
        $this->em->persist(MuteRule::forCategory($this->otherUser, $this->tech, new \DateTimeImmutable('2026-12-03')));
        $this->em->flush();

        self::assertSame(['Election night', 'Server outage', 'Match report'], $this->titles($this->repository->findAfter($this->user, $this->id('Chip news') - 1, 50)));
        self::assertSame(['Match report', 'Server outage'], $this->titles($this->repository->findBefore($this->user, 0, 2)));
        self::assertSame($visible - 2, $this->repository->countVisible($this->user));
        self::assertSame($this->ids('Election night', 'Server outage', 'Match report'), $this->own($this->repository->findUnreadIds($this->user)));
        self::assertSame($this->ids('Match report'), $this->own($this->repository->findUnreadIds($this->otherUser)), 'the rules of each user apply');
    }

    public function testUnreadAndSavedIdsAreTheUsersOwnAscending(): void
    {
        $now = new \DateTimeImmutable('2026-12-03 12:00:00');
        $this->em->persist(new UserArticleRead($this->user, $this->articles['Election night'], $now));
        $this->em->persist(new UserArticleRead($this->otherUser, $this->articles['Chip news'], $now));
        $this->em->persist(new UserArticleBookmark($this->user, $this->articles['Match report'], $now));
        $this->em->persist(new UserArticleBookmark($this->user, $this->articles['Chip news'], $now));
        $this->em->persist(new UserArticleBookmark($this->otherUser, $this->articles['Server outage'], $now));
        $this->em->flush();

        self::assertSame($this->ids('Chip news', 'Server outage', 'Match report', 'Late chip news'), $this->own($this->repository->findUnreadIds($this->user)));
        self::assertSame($this->ids('Chip news', 'Match report'), $this->repository->findSavedIds($this->user));
        self::assertSame($this->ids('Server outage'), $this->repository->findSavedIds($this->otherUser));

        $this->em->persist(MuteRule::forSource($this->user, $this->sportSource, $now));
        $this->em->flush();
        self::assertSame($this->ids('Chip news'), $this->repository->findSavedIds($this->user), 'a muted bookmark is not synced');
    }

    public function testAFeedIsMarkedReadUpToBefore(): void
    {
        $readAt = new \DateTimeImmutable('2026-12-03 12:00:00');
        $this->em->persist(new UserArticleRead($this->user, $this->articles['Chip news'], $readAt));
        $this->em->flush();

        $marked = $this->repository->markReadBefore($this->user, ReadBefore::source((int) $this->techSource->getId(), new \DateTimeImmutable('2026-12-03 07:00:00')), $readAt);

        self::assertSame(1, $marked, 'Chip news was read already, Late chip news came later');
        self::assertSame($this->ids('Server outage', 'Match report', 'Late chip news'), $this->own($this->repository->findUnreadIds($this->user)));
        self::assertSame($this->ids('Chip news', 'Election night', 'Server outage', 'Match report', 'Late chip news'), $this->own($this->repository->findUnreadIds($this->otherUser)));
    }

    public function testAGroupCoversEverySourceOfTheCategory(): void
    {
        $marked = $this->repository->markReadBefore($this->user, ReadBefore::category((int) $this->tech->getId(), new \DateTimeImmutable('2026-12-03 09:30:00')), new \DateTimeImmutable('2026-12-03 12:00:00'));

        self::assertSame(3, $marked);
        self::assertSame($this->ids('Match report', 'Late chip news'), $this->own($this->repository->findUnreadIds($this->user)));
    }

    public function testALabelCoversEverySourceOfTheCategoryWithThatName(): void
    {
        $marked = $this->repository->markReadBefore($this->user, ReadBefore::label('Fever Tech', new \DateTimeImmutable('2026-12-03 09:30:00')), new \DateTimeImmutable('2026-12-03 12:00:00'));

        self::assertSame(3, $marked);
        self::assertSame($this->ids('Match report', 'Late chip news'), $this->own($this->repository->findUnreadIds($this->user)));
        self::assertSame(0, $this->repository->markReadBefore($this->user, ReadBefore::label('Fever', new \DateTimeImmutable('2026-12-03 12:00:00')), new \DateTimeImmutable('2026-12-03 12:00:00')), 'the whole name');
    }

    public function testEverythingIsMarkedReadUpToBefore(): void
    {
        $this->repository->markReadBefore($this->user, ReadBefore::all(new \DateTimeImmutable('2026-12-03 09:00:00')), new \DateTimeImmutable('2026-12-03 12:00:00'));

        self::assertSame($this->ids('Late chip news'), $this->own($this->repository->findUnreadIds($this->user)));
        self::assertSame(
            '2026-12-03 12:00:00',
            self::getContainer()->get(UserArticleReadRepositoryInterface::class)->findByUserAndArticle($this->user, $this->articles['Match report'])?->getReadAt()->format('Y-m-d H:i:s'),
        );
        self::assertCount(5, $this->own($this->repository->findUnreadIds($this->otherUser)));
    }

    public function testAReadMarkCanBeRemoved(): void
    {
        $reads = self::getContainer()->get(UserArticleReadRepositoryInterface::class);
        $read = new UserArticleRead($this->user, $this->articles['Chip news'], new \DateTimeImmutable('2026-12-03 12:00:00'));
        $reads->save($read, flush: true);

        $reads->remove($read, flush: true);

        self::assertNull($reads->findByUserAndArticle($this->user, $this->articles['Chip news']));
    }

    private function id(string $title): int
    {
        return (int) $this->articles[$title]->getId();
    }

    /**
     * @return list<int>
     */
    private function ids(string ...$titles): array
    {
        return array_map($this->id(...), array_values($titles));
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int> the ids of the articles created here
     */
    private function own(array $ids): array
    {
        return array_values(array_intersect($ids, $this->ids(...array_keys($this->articles))));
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
