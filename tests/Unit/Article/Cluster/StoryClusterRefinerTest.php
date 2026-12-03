<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryClusterRefiner;
use App\Article\Cluster\StoryDetachRule;
use App\Article\Cluster\StoryLead;
use App\Article\Cluster\StoryLift;
use App\Article\Cluster\StoryRefinement;
use App\Article\Cluster\StoryVector;
use App\Article\Cluster\StoryVectorArticle;
use App\Article\Entity\StoryCluster;
use App\Article\Mercure\MercurePublisherServiceInterface;
use App\Article\Mercure\StoryUpdateAnnouncer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoryClusterRefiner::class)]
#[CoversClass(StoryRefinement::class)]
#[UsesClass(StoryArticle::class)]
#[UsesClass(StoryCluster::class)]
#[UsesClass(StoryDetachRule::class)]
#[UsesClass(StoryLead::class)]
#[UsesClass(StoryLift::class)]
#[UsesClass(StoryUpdateAnnouncer::class)]
#[UsesClass(StoryVector::class)]
#[UsesClass(StoryVectorArticle::class)]
final class StoryClusterRefinerTest extends TestCase
{
    private const string MODEL = 'embed-model';

    private const array EAST = [1.0, 0.0, 0.0, 0.0, 0.0];

    private const array NORTH = [0.0, 1.0, 0.0, 0.0, 0.0];

    private const array UP = [0.0, 0.0, 1.0, 0.0, 0.0];

    private InMemoryStoryClusterRepository $stories;

    private InMemoryStoryVectorRepository $vectors;

    private MercurePublisherServiceInterface&MockObject $mercure;

    protected function setUp(): void
    {
        $this->stories = new InMemoryStoryClusterRepository();
        $this->vectors = new InMemoryStoryVectorRepository($this->stories);
        $this->mercure = $this->createMock(MercurePublisherServiceInterface::class);
    }

    public function testAnArticleInAnotherLanguageJoinsTheStoryOfASimilarArticle(): void
    {
        $this->given([
            $this->article(1, 1, 'Ford stops car production in Cologne', '08:00'),
            $this->article(2, 2, 'Ford ends production in Cologne after 100 years', '09:00'),
            $this->article(3, 3, 'Fahrzeugproduktion in Köln: Ford stellt Autobau ein', '10:00'),
        ]);
        $storyId = $this->stories->existing(new \DateTimeImmutable('2026-12-03 08:00:00'), [$this->stories->articles()[0], $this->stories->articles()[1]]);
        $this->vectors->store(1, self::EAST);
        $this->vectors->store(2, [0.9, 0.3, 0.0, 0.0, 0.0]);
        $this->vectors->store(3, [0.95, 0.0, 0.2, 0.0, 0.0]);
        $story = $this->stories->findById($storyId);
        $this->mercure->expects(self::once())->method('publishStoryUpdated')->with($story, [1, 2, 3], true);

        $refinement = $this->refiner()->refine(3, self::MODEL);

        self::assertEquals(new StoryRefinement(joined: true), $refinement);
        self::assertSame([
            1 => $storyId,
            2 => $storyId,
            3 => $storyId,
        ], $this->stories->members());
        self::assertSame(['attach 3'], $this->stories->takeCalls());
        self::assertInstanceOf(StoryCluster::class, $story);
        self::assertSame(3, $story->getArticleCount());
        self::assertSame(3, $story->getSourceCount());
        self::assertEquals(new \DateTimeImmutable('2026-12-03 10:00:00'), $story->getLastSeenAt());
        self::assertEquals(new \DateTimeImmutable('2026-12-03 10:00:00'), $story->getLiftedAt(), 'a new source lifts the story like a rule join');
    }

    public function testAnArticleFormsAStoryWithASimilarArticleOutsideOne(): void
    {
        $this->given([$this->article(1, 1, 'Pentagon: China tested a weapon in space', '08:00'), $this->article(2, 2, 'Pentagon: China hat Waffe im All getestet', '06:00')]);
        $this->vectors->store(1, self::EAST);
        $this->vectors->store(2, self::EAST);
        $this->mercure->expects(self::once())->method('publishStoryUpdated')
            ->with(self::isInstanceOf(StoryCluster::class), [1, 2], true);

        $refinement = $this->refiner()->refine(2, self::MODEL);

        self::assertEquals(new StoryRefinement(joined: true), $refinement);
        self::assertSame(['save', 'attach 1,2'], $this->stories->takeCalls());
        $story = $this->stories->findByArticle(2);
        self::assertInstanceOf(StoryCluster::class, $story);
        self::assertSame($story, $this->stories->findByArticle(1));
        self::assertEquals(new \DateTimeImmutable('2026-12-03 06:00:00'), $story->getFirstSeenAt());
        self::assertEquals(new \DateTimeImmutable('2026-12-03 08:00:00'), $story->getLastSeenAt());
    }

    public function testJoinsAtExactlyTheThresholdButNotBelow(): void
    {
        $this->given([$this->article(1, 1, 'One', '08:00'), $this->article(2, 2, 'Two', '09:00'), $this->article(3, 3, 'Three', '09:00')]);
        $this->mercure->expects(self::once())->method('publishStoryUpdated');
        $this->vectors->store(1, self::EAST);
        $this->vectors->store(2, [0.7, 0.7, 0.1, 0.0, 0.0]);
        $this->vectors->store(3, [18.0, 16.0, 6.0, 3.0, 0.0]);

        self::assertEquals(new StoryRefinement(joined: true), $this->refiner()->refine(1, self::MODEL));
        self::assertSame([1, 3], $this->stories->findMemberIds((int) $this->stories->findByArticle(1)?->getId()));
    }

    public function testNothingChangesBelowTheThreshold(): void
    {
        $this->given([$this->article(1, 1, 'Warren Buffett has died', '08:00'), $this->article(2, 2, 'Three lessons from Warren Buffett', '09:00')]);
        $this->vectors->store(1, self::EAST);
        $this->vectors->store(2, [0.7, 0.7, 0.1, 0.0, 0.0]);
        $this->mercure->expects(self::never())->method('publishStoryUpdated');

        self::assertEquals(new StoryRefinement(), $this->refiner()->refine(2, self::MODEL));
        self::assertSame([], $this->stories->members());
        self::assertSame([], $this->stories->takeCalls());
    }

    public function testAnArticleOfTheSameSourceIsNoCandidate(): void
    {
        $this->given([$this->article(1, 1, 'Update: Ford closes plant', '08:00'), $this->article(2, 1, 'Ford closes plant', '09:00')]);
        $this->mercure->expects(self::never())->method('publishStoryUpdated');
        $this->vectors->store(1, self::EAST);
        $this->vectors->store(2, self::EAST);

        self::assertEquals(new StoryRefinement(), $this->refiner()->refine(2, self::MODEL));
        self::assertSame([], $this->stories->members());
    }

    public function testVectorsOfAnotherModelAreIgnored(): void
    {
        $this->given([$this->article(1, 1, 'One', '08:00'), $this->article(2, 2, 'Two', '09:00')]);
        $this->mercure->expects(self::never())->method('publishStoryUpdated');
        $this->vectors->store(1, self::EAST, 'old-model');
        $this->vectors->store(2, self::EAST);

        self::assertEquals(new StoryRefinement(), $this->refiner()->refine(2, self::MODEL), 'the candidate has another model\'s vector');
        self::assertEquals(new StoryRefinement(), $this->refiner()->refine(1, self::MODEL), 'the article has another model\'s vector');
        self::assertEquals(new StoryRefinement(), $this->refiner()->refine(2, ''), 'no model configured');
        self::assertSame([], $this->stories->members());
    }

    public function testAVectorOfAnotherLengthDoesNotMatch(): void
    {
        $this->given([$this->article(1, 1, 'One', '08:00'), $this->article(2, 2, 'Two', '09:00')]);
        $this->mercure->expects(self::never())->method('publishStoryUpdated');
        $this->vectors->store(1, [1.0, 0.0, 0.0, 0.0]);
        $this->vectors->store(2, self::EAST);

        self::assertEquals(new StoryRefinement(), $this->refiner()->refine(2, self::MODEL));
    }

    public function testTheMostSimilarArticleWinsAndTheFirstOnATie(): void
    {
        $this->given([
            $this->article(1, 1, 'A', '08:00'),
            $this->article(2, 2, 'B', '08:00'),
            $this->article(3, 3, 'C', '08:00'),
            $this->article(4, 4, 'D', '08:00'),
            $this->article(5, 5, 'E', '09:00'),
        ]);
        $this->mercure->expects(self::once())->method('publishStoryUpdated');
        $this->vectors->store(1, [0.8, 0.2, 0.0, 0.0, 0.0]);
        $this->vectors->store(2, self::EAST);
        $this->vectors->store(3, self::EAST);
        $this->vectors->store(4, [0.9, 0.1, 0.0, 0.0, 0.0]);
        $this->vectors->store(5, self::EAST);

        $this->refiner()->refine(5, self::MODEL);

        self::assertSame([2, 5], $this->stories->findMemberIds((int) $this->stories->findByArticle(5)?->getId()));
    }

    public function testAnArticleInAStoryJoinsNoOtherStory(): void
    {
        $this->given([$this->article(1, 1, 'A', '08:00'), $this->article(2, 2, 'B', '08:00'), $this->article(3, 3, 'C', '09:00')]);
        $storyId = $this->stories->existing(new \DateTimeImmutable('2026-12-03 08:00:00'), [$this->stories->articles()[0], $this->stories->articles()[2]]);
        $this->vectors->store(1, [0.9, 0.3, 0.0, 0.0, 0.0]);
        $this->vectors->store(2, self::EAST);
        $this->vectors->store(3, self::EAST);
        $this->mercure->expects(self::never())->method('publishStoryUpdated');

        self::assertEquals(new StoryRefinement(), $this->refiner()->refine(3, self::MODEL));
        self::assertSame([
            1 => $storyId,
            3 => $storyId,
        ], $this->stories->members());
        self::assertSame([], $this->stories->takeCalls());
    }

    public function testAFalseTitleMatchLeavesItsStory(): void
    {
        $this->given([
            $this->article(1, 1, 'Warren Buffett has died', '08:00'),
            $this->article(2, 2, 'Investor Warren Buffett dies at 96', '09:00'),
            $this->article(3, 3, 'Three magic beans Warren Buffett would approve of', '10:00'),
        ]);
        $storyId = $this->stories->existing(new \DateTimeImmutable('2026-12-03 08:00:00'), $this->stories->articles());
        $this->vectors->store(1, self::EAST);
        $this->vectors->store(2, [0.9, 0.3, 0.0, 0.0, 0.0]);
        $this->vectors->store(3, self::UP);
        $this->mercure->expects(self::never())->method('publishStoryUpdated');

        $refinement = $this->refiner()->refine(3, self::MODEL);

        self::assertEquals(new StoryRefinement(detached: true), $refinement);
        self::assertSame([
            1 => $storyId,
            2 => $storyId,
        ], $this->stories->members());
        self::assertSame(['detach 3 from ' . $storyId], $this->stories->takeCalls());
        self::assertSame(2, $this->stories->findById($storyId)?->getArticleCount());
    }

    public function testASimilarMemberStays(): void
    {
        $this->given([$this->article(1, 1, 'A', '08:00'), $this->article(2, 2, 'B', '09:00')]);
        $this->mercure->expects(self::never())->method('publishStoryUpdated');
        $storyId = $this->stories->existing(new \DateTimeImmutable('2026-12-03 08:00:00'), $this->stories->articles());
        $this->vectors->store(1, self::EAST);
        $this->vectors->store(2, [0.6, 0.6, 0.0, 0.0, 0.0]);

        self::assertEquals(new StoryRefinement(), $this->refiner()->refine(2, self::MODEL));
        self::assertSame([
            1 => $storyId,
            2 => $storyId,
        ], $this->stories->members());
    }

    public function testAFingerprintMemberStays(): void
    {
        $this->given([$this->article(1, 1, 'A', '08:00', 'same-text'), $this->article(2, 2, 'B', '09:00', 'same-text')]);
        $this->mercure->expects(self::never())->method('publishStoryUpdated');
        $storyId = $this->stories->existing(new \DateTimeImmutable('2026-12-03 08:00:00'), $this->stories->articles());
        $this->vectors->store(1, self::EAST);
        $this->vectors->store(2, self::UP);

        self::assertEquals(new StoryRefinement(), $this->refiner()->refine(2, self::MODEL));
        self::assertSame([
            1 => $storyId,
            2 => $storyId,
        ], $this->stories->members());
    }

    public function testWithoutAVectorOfTheFirstMemberNothingIsDetached(): void
    {
        $this->given([$this->article(1, 1, 'A', '08:00'), $this->article(2, 2, 'B', '09:00')]);
        $this->mercure->expects(self::never())->method('publishStoryUpdated');
        $storyId = $this->stories->existing(new \DateTimeImmutable('2026-12-03 08:00:00'), $this->stories->articles());
        $this->vectors->store(1, self::EAST, 'old-model');
        $this->vectors->store(2, self::UP);

        self::assertEquals(new StoryRefinement(), $this->refiner()->refine(2, self::MODEL));
        self::assertSame([
            1 => $storyId,
            2 => $storyId,
        ], $this->stories->members());
    }

    public function testDetachingFromATwoMemberStoryDissolvesIt(): void
    {
        $this->given([$this->article(1, 1, 'A', '08:00'), $this->article(2, 2, 'B', '09:00')]);
        $this->mercure->expects(self::never())->method('publishStoryUpdated');
        $storyId = $this->stories->existing(new \DateTimeImmutable('2026-12-03 08:00:00'), $this->stories->articles());
        $this->vectors->store(1, self::EAST);
        $this->vectors->store(2, self::NORTH);

        self::assertEquals(new StoryRefinement(detached: true), $this->refiner()->refine(2, self::MODEL));
        self::assertSame([], $this->stories->members());
        self::assertNull($this->stories->findById($storyId));
    }

    public function testTheFirstMemberCanLeaveAndTheNextOneLeadsTheStory(): void
    {
        $this->given([$this->article(1, 1, 'A', '07:00'), $this->article(2, 2, 'B', '08:00'), $this->article(3, 3, 'C', '09:00')]);
        $this->mercure->expects(self::never())->method('publishStoryUpdated');
        $storyId = $this->stories->existing(new \DateTimeImmutable('2026-12-03 07:00:00'), $this->stories->articles());
        $this->vectors->store(1, self::UP);
        $this->vectors->store(2, self::EAST);
        $this->vectors->store(3, [0.9, 0.3, 0.0, 0.0, 0.0]);

        self::assertEquals(new StoryRefinement(detached: true), $this->refiner()->refine(1, self::MODEL));
        self::assertSame(2, $this->stories->findLead($storyId)?->article->id);
        self::assertEquals(new \DateTimeImmutable('2026-12-03 08:00:00'), $this->stories->findById($storyId)?->getFirstSeenAt());
    }

    public function testAnArticleThatLeftAStoryCanJoinAnother(): void
    {
        $this->given([
            $this->article(1, 1, 'Warren Buffett has died', '08:00'),
            $this->article(2, 2, 'Three magic beans Warren Buffett would approve of', '09:00'),
            $this->article(3, 3, 'Three investment tips', '08:00'),
        ]);
        $leftId = $this->stories->existing(new \DateTimeImmutable('2026-12-03 08:00:00'), [$this->stories->articles()[0], $this->stories->articles()[1]]);
        $this->vectors->store(1, self::EAST);
        $this->vectors->store(2, self::UP);
        $this->vectors->store(3, self::UP);
        $this->mercure->expects(self::once())->method('publishStoryUpdated');

        self::assertEquals(new StoryRefinement(detached: true, joined: true), $this->refiner()->refine(2, self::MODEL));
        self::assertNull($this->stories->findById($leftId));
        self::assertSame([2, 3], $this->stories->findMemberIds((int) $this->stories->findByArticle(2)?->getId()));
        self::assertNull($this->stories->findByArticle(1));
    }

    public function testAnUnknownArticleChangesNothing(): void
    {
        $this->given([]);
        $this->mercure->expects(self::never())->method('publishStoryUpdated');

        self::assertEquals(new StoryRefinement(), $this->refiner()->refine(99, self::MODEL));
    }

    /**
     * @param list<StoryArticle> $articles
     */
    private function given(array $articles): void
    {
        $this->stories = new InMemoryStoryClusterRepository($articles);
        $this->vectors = new InMemoryStoryVectorRepository($this->stories);
    }

    private function refiner(): StoryClusterRefiner
    {
        return new StoryClusterRefiner($this->stories, $this->vectors, new StoryUpdateAnnouncer($this->mercure, $this->stories));
    }

    private function article(int $id, int $sourceId, string $title, string $time, ?string $fingerprint = null): StoryArticle
    {
        return new StoryArticle($id, $sourceId, $title, [], $fingerprint, new \DateTimeImmutable('2026-12-03 ' . $time . ':00'));
    }
}
