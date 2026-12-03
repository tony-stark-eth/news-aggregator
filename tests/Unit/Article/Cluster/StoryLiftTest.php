<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryLift;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoryLift::class)]
#[UsesClass(StoryArticle::class)]
final class StoryLiftTest extends TestCase
{
    private const string FIRST = '2026-12-03 08:00:00';

    public function testANewSourceWithinADayLiftsTheStory(): void
    {
        $members = [$this->member(1, 1, '08:00'), $this->member(2, 2, '14:30')];

        self::assertEquals(new \DateTimeImmutable('2026-12-03 14:30:00'), $this->liftedAt($members));
        self::assertTrue($this->liftedBy(2, $members));
        self::assertFalse($this->liftedBy(1, $members), 'the first report does not lift its own story');
    }

    public function testAFurtherArticleOfASourceInTheStoryDoesNotLiftIt(): void
    {
        $members = [$this->member(1, 1, '08:00'), $this->member(2, 2, '09:00'), $this->member(3, 1, '12:00'), $this->member(4, 2, '13:00')];

        self::assertEquals(new \DateTimeImmutable('2026-12-03 09:00:00'), $this->liftedAt($members));
        self::assertFalse($this->liftedBy(3, $members));
        self::assertFalse($this->liftedBy(4, $members));
    }

    public function testASingleSourceStoryIsNotLifted(): void
    {
        $members = [$this->member(1, 1, '08:00'), $this->member(2, 1, '10:00')];

        self::assertNull($this->liftedAt($members));
        self::assertFalse($this->liftedBy(2, $members));
    }

    public function testAJoinExactlyADayAfterTheFirstReportStillLifts(): void
    {
        $members = [$this->member(1, 1, '08:00'), $this->member(2, 2, '2026-12-04 08:00:00')];

        self::assertEquals(new \DateTimeImmutable('2026-12-04 08:00:00'), $this->liftedAt($members));
    }

    public function testAJoinMoreThanADayAfterTheFirstReportDoesNotLift(): void
    {
        $members = [$this->member(1, 1, '08:00'), $this->member(2, 2, '2026-12-04 08:00:01')];

        self::assertNull($this->liftedAt($members));
        self::assertFalse($this->liftedBy(2, $members));
    }

    public function testTheLatestLiftWinsAndOnlyItsArticleCountsAsTheLift(): void
    {
        $members = [$this->member(1, 1, '08:00'), $this->member(2, 2, '11:00'), $this->member(3, 3, '16:00'), $this->member(4, 4, '12:00')];

        self::assertEquals(new \DateTimeImmutable('2026-12-03 16:00:00'), $this->liftedAt($members));
        self::assertTrue($this->liftedBy(3, $members));
        self::assertFalse($this->liftedBy(2, $members), 'an earlier lift does not move the card any more');
        self::assertFalse($this->liftedBy(4, $members), 'a later join with an earlier report time neither');
    }

    public function testMembersCountInTheOrderTheyJoinedNotTheOrderGiven(): void
    {
        // Source 2's article 3 joined before its article 5: 3 lifts, 5 is a further article of a source in the story
        $members = [$this->member(5, 2, '15:00'), $this->member(1, 1, '08:00'), $this->member(3, 2, '10:00')];

        self::assertEquals(new \DateTimeImmutable('2026-12-03 10:00:00'), $this->liftedAt($members));
        self::assertTrue($this->liftedBy(3, $members));
        self::assertFalse($this->liftedBy(5, $members));
    }

    public function testNoMembersNoLift(): void
    {
        self::assertNull($this->liftedAt([]));
        self::assertFalse($this->liftedBy(1, []));
    }

    /**
     * @param list<StoryArticle> $members
     */
    private function liftedAt(array $members): ?\DateTimeImmutable
    {
        return StoryLift::liftedAt(new \DateTimeImmutable(self::FIRST), $members);
    }

    /**
     * @param list<StoryArticle> $members
     */
    private function liftedBy(int $articleId, array $members): bool
    {
        return StoryLift::isLiftedBy($articleId, new \DateTimeImmutable(self::FIRST), $members);
    }

    private function member(int $id, int $sourceId, string $seenAt): StoryArticle
    {
        $at = str_contains($seenAt, '-') ? $seenAt : '2026-12-03 ' . $seenAt . ':00';

        return new StoryArticle($id, $sourceId, 'Title ' . $id, [], null, new \DateTimeImmutable($at), 9);
    }
}
