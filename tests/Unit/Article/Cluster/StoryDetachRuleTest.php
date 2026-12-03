<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\StoryClusterRefiner;
use App\Article\Cluster\StoryDetachRule;
use App\Article\Cluster\StoryVector;
use App\Article\Cluster\StoryVectorArticle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoryDetachRule::class)]
#[CoversClass(StoryVectorArticle::class)]
#[UsesClass(StoryVector::class)]
final class StoryDetachRuleTest extends TestCase
{
    private const array EAST = [1.0, 0.0, 0.0, 0.0, 0.0];

    private const array NORTH = [0.0, 1.0, 0.0, 0.0, 0.0];

    private const array UP = [0.0, 0.0, 1.0, 0.0, 0.0];

    public function testAFalseTitleMatchLeaves(): void
    {
        $misfit = $this->member(3, self::UP);

        self::assertTrue(StoryDetachRule::applies($misfit, [$this->member(1, self::EAST), $this->member(2, self::NORTH), $misfit]));
        self::assertTrue(StoryDetachRule::applies($misfit, [$this->member(1, self::EAST), $this->member(2, self::NORTH)]), 'with or without itself in the list');
    }

    public function testAMemberSimilarToTheFirstMemberStays(): void
    {
        self::assertFalse(StoryDetachRule::applies($this->member(3, [0.9, 0.1, 0.0, 0.0, 0.0]), [$this->member(1, self::EAST), $this->member(2, self::NORTH)]));
    }

    public function testExactlyTheLeadSimilarityStays(): void
    {
        // cosine 0.4: 2 / 5
        self::assertFalse(StoryDetachRule::applies($this->member(2, [2.0, 4.0, 2.0, 1.0, 0.0]), [$this->member(1, self::EAST)]));
    }

    public function testAMemberSimilarToAnotherMemberStays(): void
    {
        $member = $this->member(3, self::UP);

        self::assertFalse(StoryDetachRule::applies($member, [$this->member(1, self::EAST), $this->member(2, [0.0, 0.0, 1.0, 1.0, 1.0]), $member]));
    }

    public function testExactlyTheMemberSimilarityStays(): void
    {
        // cosine 0.45 to member 2: 9 / 20
        $member = $this->member(3, self::EAST);

        self::assertFalse(StoryDetachRule::applies($member, [$this->member(1, self::UP), $this->member(2, [9.0, 17.0, 5.0, 2.0, 1.0])]));
    }

    public function testMembersWithoutAVectorDoNotKeepIt(): void
    {
        self::assertTrue(StoryDetachRule::applies($this->member(3, self::UP), [$this->member(1, self::EAST), $this->member(2, null)]));
        self::assertTrue(StoryDetachRule::applies($this->member(3, self::UP), [$this->member(1, self::EAST), $this->member(2, [1.0, 0.0])]), 'a vector of another length');
    }

    public function testNothingIsDecidedWithoutAVectorOfTheFirstMember(): void
    {
        self::assertFalse(StoryDetachRule::applies($this->member(3, self::UP), [$this->member(1, null), $this->member(2, self::NORTH)]));
        self::assertFalse(StoryDetachRule::applies($this->member(3, self::UP), [$this->member(1, [1.0, 0.0]), $this->member(2, self::NORTH)]), 'a vector of another length');
    }

    public function testAFingerprintMemberStays(): void
    {
        $copy = $this->member(3, self::UP, 'same-text');

        self::assertFalse(StoryDetachRule::applies($copy, [$this->member(1, self::EAST), $this->member(2, self::NORTH, 'same-text'), $copy]));
        self::assertTrue(StoryDetachRule::applies($this->member(3, self::UP, 'own-text'), [$this->member(1, self::EAST), $this->member(2, self::NORTH, 'same-text')]));
        self::assertTrue(StoryDetachRule::applies($this->member(3, self::UP), [$this->member(1, self::EAST), $this->member(2, self::NORTH)]), 'no fingerprint matches none');
    }

    public function testTheFirstMemberIsComparedWithTheNextOne(): void
    {
        $lead = $this->member(1, self::UP);

        self::assertTrue(StoryDetachRule::applies($lead, [$lead, $this->member(2, self::EAST), $this->member(3, self::NORTH)]));
        self::assertFalse(StoryDetachRule::applies($lead, [$lead, $this->member(2, self::UP), $this->member(3, self::NORTH)]));
    }

    public function testAStoryOfItsOwnIsNotLeft(): void
    {
        $alone = $this->member(1, self::UP);

        self::assertFalse(StoryDetachRule::applies($alone, [$alone]));
        self::assertFalse(StoryDetachRule::applies($alone, []));
    }

    public function testAnArticleSharesNoFingerprintWithItself(): void
    {
        $article = $this->member(1, null, 'same-text');

        self::assertFalse($article->sharesFingerprintWith($article));
        self::assertTrue($article->sharesFingerprintWith($this->member(2, null, 'same-text')));
    }

    public function testSimilarityNeedsTwoVectors(): void
    {
        self::assertNull($this->member(1, null)->similarity($this->member(2, self::EAST)));
        self::assertNull($this->member(1, self::EAST)->similarity($this->member(2, null)));
        self::assertSame(1.0, $this->member(1, self::EAST)->similarity($this->member(2, self::EAST)));
    }

    public function testALeavingMemberCannotMeetTheJoinThreshold(): void
    {
        // Read at run time: the refiner relies on this order instead of remembering the story an article left
        $lead = new \ReflectionClassConstant(StoryDetachRule::class, 'LEAD_SIMILARITY')->getValue();
        $member = new \ReflectionClassConstant(StoryDetachRule::class, 'MEMBER_SIMILARITY')->getValue();
        $join = new \ReflectionClassConstant(StoryClusterRefiner::class, 'JOIN_SIMILARITY')->getValue();

        self::assertLessThan($member, $lead);
        self::assertLessThan($join, $member, 'so a member that left cannot rejoin its story');
    }

    /**
     * @param list<float>|null $vector
     */
    private function member(int $id, ?array $vector, ?string $fingerprint = null): StoryVectorArticle
    {
        return new StoryVectorArticle($id, $id, $fingerprint, new \DateTimeImmutable('2026-12-03 08:00:00'), 7, $vector === null ? null : StoryVector::of($vector));
    }
}
