<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article\Cluster;

use App\Article\Cluster\RuleBasedStoryClusterer;
use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryClusterCondition;
use App\Article\Cluster\StoryClustererInterface;
use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;
use App\Article\Repository\ArticleRepository;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Article\Repository\StoryClusterRepository;
use App\Article\Repository\StoryClusterRepositoryInterface;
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
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(RuleBasedStoryClusterer::class)]
#[CoversClass(StoryClusterRepository::class)]
#[CoversClass(StoryClusterCondition::class)]
#[CoversClass(ArticleRepository::class)]
#[CoversClass(UserArticleReadRepository::class)]
final class StoryClusterTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private ArticleRepositoryInterface $articles;

    private StoryClusterRepositoryInterface $clusters;

    private \DateTimeImmutable $now;

    private User $user;

    private Category $world;

    /**
     * @var list<Source>
     */
    private array $sources = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->articles = self::getContainer()->get(ArticleRepositoryInterface::class);
        $this->clusters = self::getContainer()->get(StoryClusterRepositoryInterface::class);
        $now = self::getContainer()->get(ClockInterface::class)->now();
        // Whole seconds, as the timestamp columns store them
        $this->now = $now->setTime((int) $now->format('H'), (int) $now->format('i'), (int) $now->format('s'));
        $this->em->getConnection()->beginTransaction();
        // Other tests and dev data may share the tables; start from empty ones inside the transaction
        $this->em->getConnection()->executeStatement('DELETE FROM article');
        $this->em->getConnection()->executeStatement('DELETE FROM story_cluster');

        $this->user = new User('stories@example.com', 'x');
        $this->world = new Category('Story World', 'story-world', 10, '#3B82F6');
        $this->em->persist($this->user);
        $this->em->persist($this->world);
        foreach (['Wire One', 'Wire Two', 'Wire Three'] as $i => $name) {
            $source = new Source($name, 'https://example.com/story-' . $i . '.xml', $this->world, $this->now);
            $this->em->persist($source);
            $this->sources[] = $source;
        }

        $this->em->flush();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTwoNearDuplicatesFromTwoSourcesShareACluster(): void
    {
        $first = $this->article('Warren Buffett dies at 96, Berkshire Hathaway says', 0, '-3 hours', ['Warren Buffett', 'Berkshire Hathaway']);
        $unrelated = $this->article('Chess world championship ends in a draw', 2, '-2 hours');
        $this->em->flush();

        $clusterer = self::getContainer()->get(StoryClustererInterface::class);
        $candidates = $clusterer->recentCandidates();
        $second = $this->article('Investor Warren Buffett dies at age 96', 1, '-1 hour', ['Warren Buffett', 'Berkshire Hathaway']);
        $this->em->flush();

        $clusterId = $clusterer->cluster(StoryArticle::fromArticle($second), $candidates);

        self::assertNotNull($clusterId);
        $this->em->clear();
        self::assertSame($clusterId, $this->clusterIdOf($first));
        self::assertSame($clusterId, $this->clusterIdOf($second));
        self::assertNull($this->clusterIdOf($unrelated));
        $cluster = $this->clusters->findById($clusterId);
        self::assertInstanceOf(StoryCluster::class, $cluster);
        self::assertSame(2, $cluster->getArticleCount());
        self::assertSame(2, $cluster->getSourceCount());
        self::assertEquals($this->now->modify('-3 hours'), $cluster->getFirstSeenAt());
        self::assertEquals($this->now->modify('-1 hour'), $cluster->getLastSeenAt());
    }

    public function testTheListShowsOneCardPerStoryAndAMutedLeadDoesNotHideIt(): void
    {
        [$lead, $follower] = $this->story();
        $single = $this->article('Chess world championship ends in a draw', 2, '-30 minutes');
        $this->em->flush();

        self::assertSame([$single->getId(), $lead->getId()], $this->dashboardIds($this->user));

        $this->em->persist(MuteRule::forSource($this->user, $this->sources[0], $this->now));
        $this->em->flush();

        self::assertSame([$single->getId(), $follower->getId()], $this->dashboardIds($this->user));
        self::assertSame([$lead->getId()], $this->ids($this->articles->findPaginated(null, null, 1, 10, (int) $this->sources[0]->getId())), 'a source list shows its own articles');
    }

    public function testANewSourceLiftsTheStoryAboveNewerSinglesInTheNewestFirstListOnly(): void
    {
        $lead = $this->article('Warren Buffett dies at 96, Berkshire Hathaway says', 0, '-5 hours', ['Warren Buffett', 'Berkshire Hathaway']);
        $lead->setScore(0.1);
        $single = $this->article('Chess world championship ends in a draw', 2, '-2 hours');
        $single->setScore(0.9);
        $this->em->flush();
        $clusterer = self::getContainer()->get(StoryClustererInterface::class);
        $candidates = $clusterer->recentCandidates();
        $follower = $this->article('Investor Warren Buffett dies at age 96', 1, '-1 hour', ['Warren Buffett', 'Berkshire Hathaway']);
        $this->em->flush();

        $clusterId = $clusterer->cluster(StoryArticle::fromArticle($follower), $candidates);

        self::assertNotNull($clusterId);
        $this->em->clear();
        self::assertEquals($this->now->modify('-1 hour'), $this->clusters->findById($clusterId)?->getLiftedAt());
        self::assertSame([$lead->getId(), $single->getId()], $this->dashboardIds($this->user), 'lifted to the new source\'s time');
        self::assertSame([$single->getId(), $lead->getId()], $this->ids($this->articles->findPaginated(null, null, 1, 10, sentimentSlider: 3)), 'the mood order keeps the article\'s own time');
        self::assertSame([$single->getId(), $lead->getId()], $this->ids($this->articles->findForDigest(null, ['story-world'], 10)), 'the score order is unchanged');
    }

    public function testAFurtherArticleOfASourceInTheStoryDoesNotLiftIt(): void
    {
        [$lead] = $this->story();
        $single = $this->article('Chess world championship ends in a draw', 2, '-2 hours');
        $again = $this->article('Warren Buffett dies at 96 (update)', 0, '-1 hour');
        $this->em->flush();
        $cluster = $lead->getCluster();
        self::assertInstanceOf(StoryCluster::class, $cluster);

        $this->clusters->attach($cluster, [(int) $again->getId()]);

        self::assertEquals($this->now->modify('-3 hours'), $cluster->getLiftedAt(), 'still the second source\'s time');
        self::assertSame([$single->getId(), $lead->getId()], $this->dashboardIds($this->user));
    }

    public function testAJoinMoreThanADayAfterTheFirstReportDoesNotLift(): void
    {
        $lead = $this->article('Warren Buffett dies at 96', 0, '-30 hours');
        $late = $this->article('Warren Buffett dies at 96, a day later', 1, '-5 hours');
        $this->em->flush();
        $cluster = new StoryCluster($this->now->modify('-30 hours'), $this->now->modify('-5 hours'));
        $this->clusters->save($cluster);

        $this->clusters->attach($cluster, [(int) $lead->getId(), (int) $late->getId()]);

        self::assertNull($cluster->getLiftedAt());
    }

    public function testReliftRecomputesTheLiftFromTheMembers(): void
    {
        [$lead, $follower] = $this->story();
        $cluster = $lead->getCluster();
        self::assertInstanceOf(StoryCluster::class, $cluster);
        $cluster->liftTo(null);

        $this->clusters->relift($cluster);

        $this->em->clear();
        self::assertEquals($follower->getPublishedAt(), $this->clusters->findById((int) $cluster->getId())?->getLiftedAt());
        self::assertSame([$lead->getId(), $follower->getId()], array_map(
            static fn (StoryArticle $member): int => $member->id,
            $this->clusters->findMembers((int) $cluster->getId()),
        ));
    }

    public function testArticlesOfTheSameTimeKeepAStableOrderAcrossPages(): void
    {
        $first = $this->article('Chess world championship ends in a draw', 0, '-1 hour');
        $second = $this->article('Tennis final postponed by rain', 1, '-1 hour');
        $this->em->flush();

        $pages = [
            ...$this->ids($this->articles->findPaginated(null, null, 1, 1)),
            ...$this->ids($this->articles->findPaginated(null, null, 2, 1)),
        ];

        self::assertSame([$second->getId(), $first->getId()], $pages);
    }

    public function testABookmarkListShowsEveryArticleAtItsOwnTime(): void
    {
        [$lead, $follower] = $this->story();
        $single = $this->article('Chess world championship ends in a draw', 2, '-210 minutes');
        $this->em->flush();
        foreach ([$lead, $follower, $single] as $article) {
            $this->em->persist(new UserArticleBookmark($this->user, $article, $this->now));
        }

        $this->em->flush();

        self::assertSame(
            [$follower->getId(), $single->getId(), $lead->getId()],
            $this->ids($this->articles->findPaginated(null, null, 1, 10, bookmarkedForUser: $this->user)),
        );
    }

    public function testUnreadListAndCountsShowAStoryUntilEveryMemberIsRead(): void
    {
        [$lead, $follower] = $this->story();
        $this->article('Chess world championship ends in a draw', 2, '-30 minutes');
        $this->em->flush();
        $counts = self::getContainer()->get(UserArticleReadRepositoryInterface::class);

        self::assertSame(2, $counts->countUnreadByCategory($this->user)['total']);
        self::assertSame([
            'story-world' => 2,
        ], $counts->countUnreadByCategory($this->user)['categories']);

        $this->em->persist(new UserArticleRead($this->user, $lead, $this->now));
        $this->em->flush();

        self::assertSame(2, $counts->countUnreadByCategory($this->user)['total'], 'the unread follower now stands for the story');
        self::assertContains($follower->getId(), $this->ids($this->articles->findPaginated(null, $this->user, 1, 10)));

        $this->em->persist(new UserArticleRead($this->user, $follower, $this->now));
        $this->em->flush();

        self::assertSame(1, $counts->countUnreadByCategory($this->user)['total']);
    }

    public function testTheDigestTakesOneArticlePerStory(): void
    {
        [$lead] = $this->story();
        $this->em->flush();

        $digest = $this->articles->findForDigest($this->now->modify('-1 day'), ['story-world'], 10);

        self::assertSame([$lead->getId()], $this->ids($digest));
    }

    public function testPruningDeletesAClusterWithOneMemberLeftAndRecountsTheOthers(): void
    {
        [$lead, $follower] = $this->story();
        [$big] = $this->story(3);
        $this->em->flush();
        $followerId = (int) $follower->getId();
        $bigId = (int) $big->getCluster()?->getId();

        $this->articles->deleteByIds([(int) $lead->getId(), (int) $big->getId()]);

        self::assertSame(1, $this->clusters->pruneAfterArticleRemoval());
        $this->em->clear();
        self::assertNull($this->articles->findById($followerId)?->getCluster());
        $remaining = $this->clusters->findById($bigId);
        self::assertInstanceOf(StoryCluster::class, $remaining);
        self::assertSame(2, $remaining->getArticleCount());
        self::assertSame(2, $remaining->getSourceCount());
    }

    public function testMergingMovesTheMembersIntoTheOlderStory(): void
    {
        [$a, $b] = $this->story();
        $c = $this->article('Buffett obituary', 2, '-30 minutes');
        $this->em->flush();
        $newer = new StoryCluster($this->now->modify('-1 hour'), $this->now->modify('+1 hour'));
        $this->clusters->save($newer);
        $this->clusters->attach($newer, [(int) $c->getId()]);
        $into = $a->getCluster();
        self::assertInstanceOf(StoryCluster::class, $into);
        $newerId = (int) $newer->getId();

        $this->clusters->merge($newer, $into);
        $this->clusters->attach($into, [(int) $c->getId()]);

        $this->em->clear();
        self::assertNull($this->clusters->findById($newerId));
        $merged = $this->clusters->findById((int) $into->getId());
        self::assertInstanceOf(StoryCluster::class, $merged);
        self::assertSame(3, $merged->getArticleCount());
        self::assertSame(3, $merged->getSourceCount());
        self::assertEquals($this->now->modify('+1 hour'), $merged->getLastSeenAt());
        self::assertSame($merged->getId(), $this->clusterIdOf($b));
        self::assertSame($merged->getId(), $this->clusterIdOf($c));
    }

    public function testTheLeadIsTheFirstMember(): void
    {
        [$lead] = $this->story();
        $clusterId = (int) $lead->getCluster()?->getId();

        $found = $this->clusters->findLead($clusterId);

        self::assertNotNull($found);
        self::assertSame('Warren Buffett dies at 96 (1 of 2)', $found->article->title);
        self::assertSame($lead->getId(), $found->article->id);
        self::assertSame($clusterId, $found->article->clusterId);
        self::assertEquals($this->now->modify('-4 hours'), $found->firstSeenAt);
        self::assertNull($this->clusters->findLead($clusterId + 1000));
    }

    /**
     * Stores a story with $members articles from different sources.
     *
     * @return list<Article>
     */
    private function story(int $members = 2): array
    {
        $articles = [];
        for ($i = 0; $i < $members; $i++) {
            $articles[] = $this->article(\sprintf('Warren Buffett dies at 96 (%d of %d)', $i + 1, $members), $i, \sprintf('-%d hours', 4 - $i));
        }

        $this->em->flush();
        $cluster = new StoryCluster($this->now->modify('-4 hours'), $this->now);
        $this->clusters->save($cluster);
        $this->clusters->attach($cluster, array_map(static fn (Article $article): int => (int) $article->getId(), $articles));
        foreach ($articles as $article) {
            $this->em->refresh($article);
        }

        return $articles;
    }

    /**
     * @param list<string> $keywords
     */
    private function article(string $title, int $source, string $age, array $keywords = []): Article
    {
        $at = $this->now->modify($age);
        $article = new Article($title, 'https://example.com/story/' . md5($title . $source), $this->sources[$source], $at);
        $article->setCategory($this->world);
        $article->setPublishedAt($at);
        $article->setKeywords($keywords);
        $this->em->persist($article);

        return $article;
    }

    private function clusterIdOf(Article $article): ?int
    {
        return $this->articles->findById((int) $article->getId())?->getCluster()?->getId();
    }

    /**
     * @return list<int|null>
     */
    private function dashboardIds(User $user): array
    {
        return $this->ids($this->articles->findPaginated(null, null, 1, 10, mutedFor: $user));
    }

    /**
     * @param list<Article> $articles
     *
     * @return list<int|null>
     */
    private function ids(array $articles): array
    {
        return array_map(static fn (Article $article): ?int => $article->getId(), $articles);
    }
}
