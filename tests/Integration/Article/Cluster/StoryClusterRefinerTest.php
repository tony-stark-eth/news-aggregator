<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article\Cluster;

use App\Article\Cluster\StoryClusterRefiner;
use App\Article\Cluster\StoryClusterRefinerInterface;
use App\Article\Cluster\StoryRefinement;
use App\Article\Cluster\StoryVectorArticle;
use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Article\Repository\StoryClusterRepository;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Article\Repository\StoryVectorRepository;
use App\Article\Repository\StoryVectorRepositoryInterface;
use App\Chat\Message\GenerateEmbeddingMessage;
use App\Chat\MessageHandler\GenerateEmbeddingHandler;
use App\Chat\Service\EmbeddingServiceInterface;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(StoryClusterRefiner::class)]
#[CoversClass(StoryVectorRepository::class)]
#[CoversClass(StoryClusterRepository::class)]
#[CoversClass(GenerateEmbeddingHandler::class)]
final class StoryClusterRefinerTest extends KernelTestCase
{
    private const string MODEL = 'nvidia/nemotron-3.5-embed-1b:free';

    private const string EAST = '[1,0,0,0,0]';

    private const string NORTH = '[0,1,0,0,0]';

    private const string UP = '[0,0,1,0,0]';

    private EntityManagerInterface $em;

    private StoryClusterRepositoryInterface $clusters;

    private \DateTimeImmutable $now;

    /**
     * @var list<Source>
     */
    private array $sources = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->clusters = self::getContainer()->get(StoryClusterRepositoryInterface::class);
        $now = self::getContainer()->get(ClockInterface::class)->now();
        // Whole seconds, as the timestamp columns store them
        $this->now = $now->setTime((int) $now->format('H'), (int) $now->format('i'), (int) $now->format('s'));
        $this->em->getConnection()->beginTransaction();
        // Other tests and dev data may share the tables; start from empty ones inside the transaction
        $this->em->getConnection()->executeStatement('DELETE FROM article');
        $this->em->getConnection()->executeStatement('DELETE FROM story_cluster');

        $category = new Category('Refine World', 'refine-world', 10, '#3B82F6');
        $this->em->persist($category);
        foreach (['Wire One', 'Wire Two', 'Wire Three', 'Wire Four'] as $i => $name) {
            $source = new Source($name, 'https://example.com/refine-' . $i . '.xml', $category, $this->now);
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

    public function testArticlesWithoutVectorsStayAsTheRulesPutThem(): void
    {
        [$lead, $follower] = $this->story([
            $this->article('Ford stops car production in Cologne', 0, '-4 hours'),
            $this->article('Ford ends production in Cologne', 1, '-3 hours'),
        ]);
        $single = $this->article('Ford stellt Autobau in Köln ein', 2, '-1 hour', self::EAST);
        $this->em->flush();
        $storyId = (int) $lead->getCluster()?->getId();

        self::assertEquals(new StoryRefinement(), $this->refiner()->refine((int) $follower->getId(), self::MODEL));
        self::assertEquals(new StoryRefinement(), $this->refiner()->refine((int) $single->getId(), self::MODEL), 'no candidate has a vector');

        $this->em->clear();
        self::assertSame([$lead->getId(), $follower->getId()], $this->clusters->findMemberIds($storyId));
        self::assertSame(2, $this->clusters->findById($storyId)?->getArticleCount());
    }

    public function testAnEmbeddingJoinUpdatesTheCountsAndTheLift(): void
    {
        [$lead, $follower] = $this->story([
            $this->article('Ford stops car production in Cologne', 0, '-5 hours', self::EAST),
            $this->article('Ford ends production in Cologne', 1, '-4 hours', '[0.9,0.3,0,0,0]'),
        ]);
        $german = $this->article('Fahrzeugproduktion in Köln: Ford stellt Autobau ein', 2, '-1 hour', '[0.95,0,0.2,0,0]');
        $this->em->flush();
        $storyId = (int) $lead->getCluster()?->getId();

        self::assertEquals(new StoryRefinement(joined: true), $this->refiner()->refine((int) $german->getId(), self::MODEL));

        $this->em->clear();
        $story = $this->clusters->findById($storyId);
        self::assertInstanceOf(StoryCluster::class, $story);
        self::assertSame([$lead->getId(), $follower->getId(), $german->getId()], $this->clusters->findMemberIds($storyId));
        self::assertSame(3, $story->getArticleCount());
        self::assertSame(3, $story->getSourceCount());
        self::assertEquals($this->now->modify('-1 hour'), $story->getLastSeenAt());
        self::assertEquals($this->now->modify('-1 hour'), $story->getLiftedAt());
    }

    public function testTwoSimilarArticlesOutsideAStoryFormOne(): void
    {
        $english = $this->article('Pentagon: China tested a weapon in space', 0, '-3 hours', self::EAST);
        $german = $this->article('Pentagon: China hat Waffe im All getestet', 1, '-2 hours', self::EAST);
        $this->em->flush();

        self::assertEquals(new StoryRefinement(joined: true), $this->refiner()->refine((int) $german->getId(), self::MODEL));

        $this->em->clear();
        $story = $this->clusters->findByArticle((int) $english->getId());
        self::assertInstanceOf(StoryCluster::class, $story);
        self::assertSame([$english->getId(), $german->getId()], $this->clusters->findMemberIds((int) $story->getId()));
        self::assertEquals($this->now->modify('-3 hours'), $story->getFirstSeenAt());
        self::assertEquals($this->now->modify('-2 hours'), $story->getLiftedAt());
    }

    public function testCandidatesComeFromOtherSourcesWithinTheWindowAndWithTheModel(): void
    {
        $article = $this->article('The article', 0, '-50 hours', self::EAST);
        $inside = $this->article('Two days later, other source', 1, '-3 hours', self::EAST);
        $fetchedOnly = $this->article('No publication date', 2, '-60 hours', self::EAST);
        $fetchedOnly->setPublishedAt(null);
        $this->article('Same source', 0, '-49 hours', self::EAST);
        $this->article('Outside the window', 1, '-99 hours', self::EAST);
        $this->article('Another model', 2, '-49 hours', self::EAST, 'old-model');
        $this->article('No vector', 3, '-49 hours');
        $this->em->flush();

        $vectors = self::getContainer()->get(StoryVectorRepositoryInterface::class);
        $self = $vectors->findVectorArticle((int) $article->getId(), self::MODEL);
        self::assertInstanceOf(StoryVectorArticle::class, $self);
        self::assertNull($vectors->findVectorArticle((int) $article->getId(), 'old-model'));

        $ids = array_map(static fn (StoryVectorArticle $candidate): int => $candidate->id, [...$vectors->findVectorCandidates($self, self::MODEL)]);
        sort($ids);

        self::assertSame([$inside->getId(), $fetchedOnly->getId()], $ids);
    }

    public function testAStoryThatStartedMoreThanAWeekBeforeTakesNoMember(): void
    {
        $old = $this->article('Ongoing war coverage', 0, '-2 hours', self::EAST);
        $this->em->flush();
        $story = new StoryCluster($this->now->modify('-8 days'), $this->now->modify('-2 hours'));
        $this->clusters->save($story);
        $this->clusters->attach($story, [(int) $old->getId()]);
        $young = new StoryCluster($this->now->modify('-6 days'), $this->now->modify('-2 hours'));
        $this->clusters->save($young);
        $inYoung = $this->article('Ongoing war coverage, day six', 2, '-2 hours', '[0.9,0.1,0,0,0]');
        $this->em->flush();
        $this->clusters->attach($young, [(int) $inYoung->getId()]);
        $article = $this->article('War coverage today', 1, '-1 hour', self::EAST);
        $this->em->flush();

        $this->refiner()->refine((int) $article->getId(), self::MODEL);

        $this->em->clear();
        self::assertSame($young->getId(), $this->clusters->findByArticle((int) $article->getId())?->getId());
    }

    public function testAFalseTitleMatchLeavesAndTheStoryIsRecounted(): void
    {
        [$lead, $follower, $misfit] = $this->story([
            $this->article('Warren Buffett has died', 0, '-5 hours', self::EAST),
            $this->article('Investor Warren Buffett dies at 96', 1, '-4 hours', '[0.9,0.3,0,0,0]'),
            $this->article('Three magic beans Warren Buffett would approve of', 2, '-3 hours', self::UP),
        ]);
        $storyId = (int) $lead->getCluster()?->getId();

        self::assertEquals(new StoryRefinement(detached: true), $this->refiner()->refine((int) $misfit->getId(), self::MODEL));

        $this->em->clear();
        $story = $this->clusters->findById($storyId);
        self::assertInstanceOf(StoryCluster::class, $story);
        self::assertSame([$lead->getId(), $follower->getId()], $this->clusters->findMemberIds($storyId));
        self::assertSame(2, $story->getArticleCount());
        self::assertSame(2, $story->getSourceCount());
        self::assertEquals($this->now->modify('-4 hours'), $story->getLastSeenAt());
        self::assertEquals($this->now->modify('-4 hours'), $story->getLiftedAt(), 'relifted without the member');
    }

    public function testWhenTheFirstMemberLeavesTheNextOneLeads(): void
    {
        [$lead, $second, $third] = $this->story([
            $this->article('Misfit first', 0, '-6 hours', self::UP),
            $this->article('The story', 1, '-5 hours', self::EAST),
            $this->article('The story again', 2, '-4 hours', '[0.9,0.3,0,0,0]'),
        ]);
        $storyId = (int) $second->getCluster()?->getId();

        self::assertTrue($this->refiner()->refine((int) $lead->getId(), self::MODEL)->detached);

        $this->em->clear();
        self::assertSame($second->getId(), $this->clusters->findLead($storyId)?->article->id);
        $story = $this->clusters->findById($storyId);
        self::assertEquals($this->now->modify('-5 hours'), $story?->getFirstSeenAt());
        self::assertEquals($this->now->modify('-4 hours'), $story?->getLiftedAt());
        self::assertSame([$second->getId(), $third->getId()], $this->clusters->findMemberIds($storyId));
    }

    public function testDetachingFromATwoMemberStoryDeletesIt(): void
    {
        [$lead, $follower] = $this->story([
            $this->article('Warren Buffett has died', 0, '-5 hours', self::EAST),
            $this->article('Warren Buffett lookalike contest', 1, '-4 hours', self::NORTH),
        ]);
        $storyId = (int) $lead->getCluster()?->getId();

        self::assertEquals(new StoryRefinement(detached: true), $this->refiner()->refine((int) $follower->getId(), self::MODEL));

        $this->em->clear();
        self::assertNull($this->clusters->findById($storyId));
        self::assertNull($this->clusters->findByArticle((int) $lead->getId()));
        self::assertNull($this->clusters->findByArticle((int) $follower->getId()));
    }

    public function testTheHandlerStoresTheVectorAndRefinesTheStories(): void
    {
        $english = $this->article('Pentagon: China tested a weapon in space', 0, '-3 hours', self::EAST);
        $german = $this->article('Pentagon: China hat Waffe im All getestet', 1, '-2 hours');
        $this->em->flush();

        $this->handler($this->refiner())(new GenerateEmbeddingMessage((int) $german->getId()));

        $this->em->clear();
        self::assertSame(self::MODEL, self::getContainer()->get(ArticleRepositoryInterface::class)->findById((int) $german->getId())?->getEmbeddingModel());
        $story = $this->clusters->findByArticle((int) $english->getId());
        self::assertInstanceOf(StoryCluster::class, $story);
        self::assertSame($story->getId(), $this->clusters->findByArticle((int) $german->getId())?->getId());
    }

    public function testAFailingRefinementKeepsTheVector(): void
    {
        $article = $this->article('Pentagon: China hat Waffe im All getestet', 1, '-2 hours');
        $this->em->flush();
        $refiner = $this->createStub(StoryClusterRefinerInterface::class);
        $refiner->method('refine')->willThrowException(new \RuntimeException('database gone'));

        $this->handler($refiner)(new GenerateEmbeddingMessage((int) $article->getId()));

        $this->em->clear();
        self::assertSame('[1,0,0,0,0]', self::getContainer()->get(ArticleRepositoryInterface::class)->findById((int) $article->getId())?->getEmbedding());
    }

    public function testTheContainerProvidesTheRefiner(): void
    {
        self::assertInstanceOf(StoryClusterRefiner::class, $this->refiner());
    }

    private function refiner(): StoryClusterRefinerInterface
    {
        return self::getContainer()->get(StoryClusterRefinerInterface::class);
    }

    private function handler(StoryClusterRefinerInterface $refiner): GenerateEmbeddingHandler
    {
        $embeddings = $this->createStub(EmbeddingServiceInterface::class);
        $embeddings->method('embed')->willReturn([1.0, 0.0, 0.0, 0.0, 0.0]);
        $embeddings->method('getModel')->willReturn(self::MODEL);

        return new GenerateEmbeddingHandler(
            self::getContainer()->get(ArticleRepositoryInterface::class),
            $embeddings,
            $refiner,
            $this->createStub(LoggerInterface::class),
        );
    }

    /**
     * Puts the stored articles into one story, as the title rules would.
     *
     * @param non-empty-list<Article> $articles
     *
     * @return non-empty-list<Article>
     */
    private function story(array $articles): array
    {
        $this->em->flush();
        $seenAt = array_map(static fn (Article $article): \DateTimeImmutable => $article->getPublishedAt() ?? $article->getFetchedAt(), $articles);
        $cluster = new StoryCluster(min($seenAt), max($seenAt));
        $this->clusters->save($cluster);
        $this->clusters->attach($cluster, array_map(static fn (Article $article): int => (int) $article->getId(), $articles));
        foreach ($articles as $article) {
            $this->em->refresh($article);
        }

        return $articles;
    }

    private function article(string $title, int $source, string $age, ?string $vector = null, string $model = self::MODEL): Article
    {
        $at = $this->now->modify($age);
        $article = new Article($title, 'https://example.com/refine/' . md5($title . $source . $age), $this->sources[$source], $at);
        $article->setPublishedAt($at);
        if ($vector !== null) {
            $article->setEmbedding($vector, $model);
        }

        $this->em->persist($article);

        return $article;
    }
}
