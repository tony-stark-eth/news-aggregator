<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\RuleBasedStoryClusterer;
use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryCandidate;
use App\Article\Cluster\StoryCandidateSet;
use App\Article\Cluster\StoryLead;
use App\Article\Cluster\StorySimilarity;
use App\Article\Cluster\StoryTokenizer;
use App\Article\Cluster\StoryTokens;
use App\Article\Entity\StoryCluster;
use App\Shared\Text\StopWords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(RuleBasedStoryClusterer::class)]
#[UsesClass(StoryArticle::class)]
#[UsesClass(StoryCandidate::class)]
#[UsesClass(StoryCandidateSet::class)]
#[UsesClass(StoryLead::class)]
#[UsesClass(StorySimilarity::class)]
#[UsesClass(StoryTokenizer::class)]
#[UsesClass(StoryTokens::class)]
#[UsesClass(StopWords::class)]
#[UsesClass(StoryCluster::class)]
final class RuleBasedStoryClustererTest extends TestCase
{
    private const string NOW = '2026-12-03 12:00:00';

    private const string BUFFETT = 'Warren Buffett dies at 96';

    private InMemoryStoryClusterRepository $repository;

    private RuleBasedStoryClusterer $clusterer;

    protected function setUp(): void
    {
        $this->repository = new InMemoryStoryClusterRepository();
        $this->clusterer = new RuleBasedStoryClusterer(
            $this->repository,
            new StoryTokenizer(),
            new StorySimilarity(),
            new MockClock(self::NOW),
        );
    }

    public function testRecentCandidatesLoadTheLastTwoDaysOnFirstUse(): void
    {
        $this->repository->remember($this->article(1, 1, self::BUFFETT));
        $candidates = $this->clusterer->recentCandidates();

        self::assertNull($this->repository->loadedSince(), 'nothing loaded before use');

        // The new article is stored before clustering, so the loader finds it too
        $clusterId = $this->cluster($this->article(2, 2, 'Investor ' . self::BUFFETT), $candidates);

        self::assertEquals(new \DateTimeImmutable('2026-12-01 12:00:00'), $this->repository->loadedSince());
        self::assertSame(3000, $this->repository->loadLimit());
        self::assertSame(1, $clusterId);
        self::assertSame([
            1 => 1,
            2 => 1,
        ], $this->repository->members());
    }

    public function testAnArticleWithoutMatchStaysSingleButCanBeMatchedLater(): void
    {
        $candidates = new StoryCandidateSet();

        self::assertNull($this->cluster($this->article(1, 1, self::BUFFETT), $candidates));
        self::assertSame([], $this->repository->takeCalls());
        self::assertNull($candidates->clusterOf(1));

        self::assertSame(1, $this->cluster($this->article(2, 2, 'Investor ' . self::BUFFETT), $candidates));
        self::assertSame(1, $candidates->clusterOf(1));
        self::assertSame(1, $candidates->clusterOf(2));
    }

    public function testTwoMatchingArticlesFormAStory(): void
    {
        $candidates = new StoryCandidateSet();
        $this->cluster($this->article(1, 1, self::BUFFETT, minutes: -90), $candidates);

        $clusterId = $this->cluster($this->article(2, 2, 'Investor ' . self::BUFFETT), $candidates);

        self::assertSame(1, $clusterId);
        self::assertSame(['save', 'attach 1,2'], $this->repository->takeCalls());
        $cluster = $this->stored(1);
        self::assertSame(2, $cluster->getArticleCount());
        self::assertSame(2, $cluster->getSourceCount());
        self::assertEquals(new \DateTimeImmutable('2026-12-03 10:30:00'), $cluster->getFirstSeenAt());
        self::assertEquals(new \DateTimeImmutable(self::NOW), $cluster->getLastSeenAt());
    }

    public function testAMatchJoinsTheStoryOfItsMatch(): void
    {
        $candidates = new StoryCandidateSet();
        $this->cluster($this->article(1, 1, self::BUFFETT, minutes: -120), $candidates);
        $this->cluster($this->article(2, 2, 'Investor ' . self::BUFFETT, minutes: -60), $candidates);
        $this->repository->takeCalls();

        $clusterId = $this->cluster($this->article(3, 3, 'Billionaire ' . self::BUFFETT, minutes: 30), $candidates);

        self::assertSame(1, $clusterId);
        self::assertSame(['lead 1', 'attach 3'], $this->repository->takeCalls());
        self::assertSame(3, $this->stored(1)->getSourceCount());
        self::assertEquals(new \DateTimeImmutable('2026-12-03 12:30:00'), $this->stored(1)->getLastSeenAt());
        self::assertSame(1, $candidates->clusterOf(3));
    }

    public function testAStoryOfExactlySevenDaysStillTakesMembers(): void
    {
        $candidates = new StoryCandidateSet();
        $lead = $this->article(1, 1, self::BUFFETT, minutes: -60);
        $this->repository->remember($lead);
        $clusterId = $this->repository->existing(new \DateTimeImmutable('2026-11-26 12:00:00'), [$lead]);
        $candidates->add($this->candidateOf($lead, $clusterId));

        self::assertSame($clusterId, $this->cluster($this->article(2, 2, 'Investor ' . self::BUFFETT), $candidates));
    }

    public function testAStoryOlderThanSevenDaysTakesNoMembers(): void
    {
        $candidates = new StoryCandidateSet();
        $lead = $this->article(1, 1, self::BUFFETT, minutes: -60);
        $this->repository->remember($lead);
        $clusterId = $this->repository->existing(new \DateTimeImmutable('2026-11-26 11:59:59'), [$lead]);
        $candidates->add($this->candidateOf($lead, $clusterId));

        self::assertNull($this->cluster($this->article(2, 2, 'Investor ' . self::BUFFETT), $candidates));
        self::assertNull($this->cluster($this->article(3, 2, 'Billionaire ' . self::BUFFETT), $candidates), 'same source as article 2');
        self::assertSame(['lead 1'], $this->repository->takeCalls(), 'the lead is looked up once');
    }

    public function testANewMemberMustMatchTheFirstMember(): void
    {
        $candidates = new StoryCandidateSet();
        $first = $this->article(1, 1, 'Berkshire Hathaway names new chairman', minutes: -300);
        $match = $this->article(2, 2, 'Investor ' . self::BUFFETT, minutes: -60);
        $this->repository->remember($first);
        $this->repository->remember($match);
        $clusterId = $this->repository->existing(new \DateTimeImmutable('2026-12-03 07:00:00'), [$first, $match]);
        $candidates->add($this->candidateOf($match, $clusterId));

        self::assertNull($this->cluster($this->article(3, 3, self::BUFFETT), $candidates));
    }

    public function testMatchingTwoMembersButNotTheFirstIsNotEnough(): void
    {
        $candidates = new StoryCandidateSet();
        $first = $this->article(1, 1, 'Warren Buffett dies at 96, Berkshire says', minutes: -300);
        $members = [$this->article(2, 2, 'How to invest like Warren Buffett in 2026', minutes: -120), $this->article(3, 3, 'Invest like Warren Buffett in 2026, advisers say', minutes: -60)];
        foreach ([$first, ...$members] as $article) {
            $this->repository->remember($article);
        }

        $clusterId = $this->repository->existing(new \DateTimeImmutable('2026-12-03 07:00:00'), [$first, ...$members]);
        foreach ($members as $member) {
            $candidates->add($this->candidateOf($member, $clusterId));
        }

        self::assertNull($this->cluster($this->article(4, 4, 'Invest like Warren Buffett in 2026: five rules'), $candidates));
    }

    public function testTheFirstMemberMayComeFromTheSameSource(): void
    {
        $candidates = new StoryCandidateSet();
        $first = $this->article(1, 3, self::BUFFETT, minutes: -120);
        $match = $this->article(2, 2, 'Investor ' . self::BUFFETT, minutes: -60);
        $this->repository->remember($first);
        $this->repository->remember($match);
        $clusterId = $this->repository->existing(new \DateTimeImmutable('2026-12-03 10:00:00'), [$first, $match]);
        $candidates->add($this->candidateOf($match, $clusterId));

        self::assertSame($clusterId, $this->cluster($this->article(3, 3, self::BUFFETT . ', family says'), $candidates));
    }

    public function testMatchesInTwoStoriesMergeIntoTheOlderOne(): void
    {
        $candidates = new StoryCandidateSet();
        $older = [$this->article(1, 1, self::BUFFETT, minutes: -240), $this->article(2, 2, 'Investor ' . self::BUFFETT, minutes: -200)];
        $newer = [$this->article(3, 3, 'Oracle of Omaha ' . self::BUFFETT, minutes: -100), $this->article(4, 4, 'Legendary ' . self::BUFFETT, minutes: -90)];
        foreach ([...$older, ...$newer] as $article) {
            $this->repository->remember($article);
        }

        $olderId = $this->repository->existing(new \DateTimeImmutable('2026-12-03 08:00:00'), $older);
        $newerId = $this->repository->existing(new \DateTimeImmutable('2026-12-03 10:20:00'), $newer);
        foreach ($older as $article) {
            $candidates->add($this->candidateOf($article, $olderId));
        }

        foreach ($newer as $article) {
            $candidates->add($this->candidateOf($article, $newerId));
        }

        $clusterId = $this->cluster($this->article(5, 5, 'Oracle of Omaha ' . self::BUFFETT), $candidates);

        self::assertSame($olderId, $clusterId);
        self::assertSame(['lead 2', 'lead 1', 'merge 2 into 1', 'attach 5'], $this->repository->takeCalls(), 'the best match lies in the newer story');
        self::assertNull($this->repository->findById($newerId));
        self::assertSame(5, $this->stored($olderId)->getArticleCount());
        self::assertSame($olderId, $candidates->clusterOf(3));
        self::assertSame($olderId, $candidates->clusterOf(4));
    }

    public function testTheBestMatchBecomesThePartner(): void
    {
        $candidates = new StoryCandidateSet();
        $weaker = $this->article(1, 1, 'Warren Buffett dies, family says', minutes: -60);
        $better = $this->article(2, 2, 'Berkshire founder Warren Buffett dies at 96', minutes: -50);
        foreach ([$weaker, $better] as $article) {
            $this->repository->remember($article);
            $candidates->add($this->candidateOf($article, null));
        }

        $this->cluster($this->article(3, 3, 'Warren Buffett, Berkshire founder, dies'), $candidates);

        self::assertSame(['save', 'attach 2,3'], $this->repository->takeCalls());
        self::assertNull($candidates->clusterOf(1));
    }

    public function testAnExistingStoryWinsOverABetterSingleMatch(): void
    {
        $candidates = new StoryCandidateSet();
        $first = $this->article(1, 1, self::BUFFETT, minutes: -300);
        $member = $this->article(2, 2, 'Warren Buffett dies, family says', minutes: -120);
        $single = $this->article(3, 3, 'Investor Warren Buffett dies at 96', minutes: -60);
        foreach ([$first, $member, $single] as $article) {
            $this->repository->remember($article);
        }

        $clusterId = $this->repository->existing(new \DateTimeImmutable('2026-12-03 07:00:00'), [$first, $member]);
        $candidates->add($this->candidateOf($single, null));
        $candidates->add($this->candidateOf($member, $clusterId));

        self::assertSame($clusterId, $this->cluster($this->article(4, 4, 'Investor Warren Buffett dies at 96 in Omaha'), $candidates));
        self::assertNull($candidates->clusterOf(3));
    }

    public function testArticlesMoreThanTwoDaysApartDoNotMatch(): void
    {
        $candidates = new StoryCandidateSet();
        $this->cluster($this->article(1, 1, self::BUFFETT, minutes: -2881), $candidates);
        self::assertNull($this->cluster($this->article(2, 2, 'Investor ' . self::BUFFETT), $candidates));

        $this->cluster($this->article(3, 3, self::BUFFETT, minutes: -2880), $candidates);
        self::assertNotNull($this->cluster($this->article(4, 4, 'Investor ' . self::BUFFETT), $candidates));
    }

    public function testAnArticleInAStoryKeepsIt(): void
    {
        $candidates = new StoryCandidateSet();
        $this->cluster($this->article(1, 1, self::BUFFETT, minutes: -60), $candidates);

        self::assertSame(7, $this->cluster($this->article(2, 2, 'Investor ' . self::BUFFETT, clusterId: 7), $candidates));
        self::assertSame([], $this->repository->takeCalls());
        self::assertSame(7, $candidates->clusterOf(2));
    }

    private function stored(int $clusterId): StoryCluster
    {
        $cluster = $this->repository->findById($clusterId);
        self::assertInstanceOf(StoryCluster::class, $cluster);

        return $cluster;
    }

    private function cluster(StoryArticle $article, StoryCandidateSet $candidates): ?int
    {
        $this->repository->remember($article);

        return $this->clusterer->cluster($article, $candidates);
    }

    private function article(int $id, int $sourceId, string $title, int $minutes = 0, ?int $clusterId = null): StoryArticle
    {
        $seenAt = new \DateTimeImmutable(self::NOW)->modify(\sprintf('%+d minutes', $minutes));

        return new StoryArticle($id, $sourceId, $title, [], null, $seenAt, $clusterId);
    }

    private function candidateOf(StoryArticle $article, ?int $clusterId): StoryCandidate
    {
        $withCluster = new StoryArticle($article->id, $article->sourceId, $article->title, [], null, $article->seenAt, $clusterId);

        return new StoryCandidate($withCluster, new StoryTokenizer()->tokenize($article->title, []));
    }
}
