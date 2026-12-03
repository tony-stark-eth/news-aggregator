<?php

declare(strict_types=1);

namespace App\Tests\Integration\User;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepository;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Repository\MuteRuleRepository;
use App\User\Repository\MuteRuleRepositoryInterface;
use App\User\Repository\UserArticleReadRepository;
use App\User\Repository\UserArticleReadRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(MuteRuleRepository::class)]
#[CoversClass(ArticleRepository::class)]
#[CoversClass(UserArticleReadRepository::class)]
final class MuteRuleFilterTest extends KernelTestCase
{
    private const string NOW = '2026-12-03 09:00:00';

    private EntityManagerInterface $em;

    private ArticleRepositoryInterface $articles;

    private MuteRuleRepositoryInterface $rules;

    private User $user;

    private User $otherUser;

    private Source $techSource;

    private Source $sportSource;

    private Category $sport;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->articles = self::getContainer()->get(ArticleRepositoryInterface::class);
        $this->rules = self::getContainer()->get(MuteRuleRepositoryInterface::class);
        $this->em->getConnection()->beginTransaction();
        // Other tests and dev data may share the table; start from an empty one inside the transaction
        $this->em->getConnection()->executeStatement('DELETE FROM article');

        $this->user = new User('mute-filter@example.com', 'x');
        $this->otherUser = new User('mute-filter-other@example.com', 'x');
        $tech = new Category('Mute Tech', 'mute-tech', 10, '#3B82F6');
        $this->sport = new Category('Mute Sport', 'mute-sport', 10, '#22C55E');
        $this->techSource = new Source('Mute Tech Feed', 'https://example.com/mute-tech.xml', $tech, new \DateTimeImmutable(self::NOW));
        $this->sportSource = new Source('Mute Sport Feed', 'https://example.com/mute-sport.xml', $this->sport, new \DateTimeImmutable(self::NOW));
        foreach ([$this->user, $this->otherUser, $tech, $this->sport, $this->techSource, $this->sportSource] as $entity) {
            $this->em->persist($entity);
        }
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testWithoutRulesEveryArticleIsShown(): void
    {
        $this->createArticles();

        self::assertSame(['Chip news', 'ELECTION night', 'Quiet day', 'Match report'], $this->dashboardTitles($this->user));
    }

    public function testAKeywordHidesTitlesAndSummariesInAnyCase(): void
    {
        $this->createArticles();
        $this->mute(MuteRule::forKeyword($this->user, 'Election', new \DateTimeImmutable(self::NOW)));

        self::assertSame(['Chip news', 'Match report'], $this->dashboardTitles($this->user));
        self::assertSame(['Chip news', 'ELECTION night', 'Quiet day', 'Match report'], $this->dashboardTitles($this->otherUser), 'rules of another user do not apply');
        self::assertCount(4, $this->articles->findPaginated(null, null, 1, 10), 'no user, no filter');
    }

    public function testASourceRuleHidesItsArticles(): void
    {
        $this->createArticles();
        $this->mute(MuteRule::forSource($this->user, $this->techSource, new \DateTimeImmutable(self::NOW)));

        self::assertSame(['Match report'], $this->dashboardTitles($this->user));
    }

    public function testACategoryRuleHidesItsArticles(): void
    {
        $this->createArticles();
        $this->mute(MuteRule::forCategory($this->user, $this->sport, new \DateTimeImmutable(self::NOW)));

        self::assertSame(['Chip news', 'ELECTION night', 'Quiet day'], $this->dashboardTitles($this->user));
    }

    public function testSearchResultsLeaveMutedArticlesOut(): void
    {
        $ids = array_map(static fn (Article $article): int => (int) $article->getId(), $this->createArticles());
        $this->mute(MuteRule::forKeyword($this->user, 'match', new \DateTimeImmutable(self::NOW)));

        self::assertCount(3, $this->articles->findByIds($ids, $this->user));
        self::assertCount(4, $this->articles->findByIds($ids));
    }

    public function testUnreadCountsLeaveMutedArticlesOut(): void
    {
        $this->createArticles();
        $this->mute(MuteRule::forCategory($this->user, $this->sport, new \DateTimeImmutable(self::NOW)));
        $this->mute(MuteRule::forKeyword($this->user, 'chip', new \DateTimeImmutable(self::NOW)));

        $counts = self::getContainer()->get(UserArticleReadRepositoryInterface::class)->countUnreadByCategory($this->user);

        self::assertSame(2, $counts['total']);
        self::assertSame([
            'mute-tech' => 2,
        ], $counts['categories']);
    }

    public function testTheMutedArticlesOfTheLastDaysAreFoundNewestFirst(): void
    {
        $this->createArticles();
        $old = new Article('Old election', 'https://example.com/mute/old', $this->techSource, new \DateTimeImmutable('2026-11-20 09:00:00'));
        $this->em->persist($old);
        $this->em->flush();
        $this->mute(MuteRule::forKeyword($this->user, 'election', new \DateTimeImmutable(self::NOW)));
        $this->mute(MuteRule::forCategory($this->user, $this->sport, new \DateTimeImmutable(self::NOW)));

        $titles = static fn (array $articles): array => array_map(static fn (Article $article): string => $article->getTitle(), $articles);
        $since = new \DateTimeImmutable('2026-11-26 09:00:00');

        self::assertSame(['ELECTION night', 'Quiet day', 'Match report'], $titles($this->articles->findMuted($this->user, $since, 10)));
        self::assertSame(['ELECTION night'], $titles($this->articles->findMuted($this->user, $since, 1)));
        self::assertSame([], $this->articles->findMuted($this->otherUser, $since, 10));
    }

    public function testRulesAreListedNewestFirstAndOnlyForTheirUser(): void
    {
        $older = MuteRule::forKeyword($this->user, 'older', new \DateTimeImmutable('2026-12-01 09:00:00'));
        $newer = MuteRule::forSource($this->user, $this->techSource, new \DateTimeImmutable(self::NOW));
        $this->mute($older);
        $this->mute($newer);
        $this->mute(MuteRule::forKeyword($this->otherUser, 'other', new \DateTimeImmutable(self::NOW)));

        self::assertSame([$newer, $older], $this->rules->findByUser($this->user));
        self::assertSame($older, $this->rules->findOneByIdAndUser((int) $older->getId(), $this->user));
        self::assertNull($this->rules->findOneByIdAndUser((int) $older->getId(), $this->otherUser));

        $this->rules->remove($older, flush: true);
        self::assertSame([$newer], $this->rules->findByUser($this->user));
    }

    /**
     * @return list<Article>
     */
    private function createArticles(): array
    {
        $articles = [
            $this->article('Chip news', null, $this->techSource, '08:00'),
            $this->article('ELECTION night', null, $this->techSource, '07:00'),
            $this->article('Quiet day', 'Turnout in the election was low', $this->techSource, '06:00'),
            $this->article('Match report', null, $this->sportSource, '05:00'),
        ];
        $this->em->flush();

        return $articles;
    }

    private function article(string $title, ?string $summary, Source $source, string $time): Article
    {
        $article = new Article($title, 'https://example.com/mute/' . md5($title), $source, new \DateTimeImmutable('2026-12-03 ' . $time));
        $article->setCategory($source->getCategory());
        $article->setPublishedAt(new \DateTimeImmutable('2026-12-03 ' . $time));
        if ($summary !== null) {
            $article->setSummary($summary);
        }

        $this->em->persist($article);

        return $article;
    }

    private function mute(MuteRule $rule): void
    {
        $this->rules->save($rule, flush: true);
    }

    /**
     * @return list<string>
     */
    private function dashboardTitles(User $user): array
    {
        return array_map(
            static fn (Article $article): string => $article->getTitle(),
            $this->articles->findPaginated(null, null, 1, 10, mutedFor: $user),
        );
    }
}
