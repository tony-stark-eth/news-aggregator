<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryCandidate;
use App\Article\Cluster\StoryCandidateSet;
use App\Article\Cluster\StoryLead;
use App\Article\Cluster\StoryTokens;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoryCandidateSet::class)]
#[CoversClass(StoryCandidate::class)]
#[UsesClass(StoryArticle::class)]
#[UsesClass(StoryTokens::class)]
#[UsesClass(StoryLead::class)]
final class StoryCandidateSetTest extends TestCase
{
    private const int HOUR = 3600;

    public function testLoadsOnFirstUseAndOnlyOnce(): void
    {
        $loads = new \ArrayObject();
        $set = new StoryCandidateSet(function () use ($loads): array {
            $loads->append('load');

            return [$this->candidate(1, ['merkel', 'afd'], clusterId: 9)];
        });

        self::assertCount(0, $loads, 'nothing loaded before use');
        self::assertSame([1], $this->ids($set->near($this->candidate(2, ['merkel']), self::HOUR)));
        $set->add($this->candidate(3, ['afd']));
        self::assertSame([1, 3], $this->ids($set->near($this->candidate(4, ['afd']), self::HOUR)));
        self::assertCount(1, $loads);
        self::assertSame(9, $set->clusterOf(1));
    }

    public function testAddLoadsTheRecentArticlesFirst(): void
    {
        $set = new StoryCandidateSet(fn (): array => [$this->candidate(1, ['merkel'], clusterId: 9)]);
        $set->add($this->candidate(2, ['merkel']));

        self::assertSame(9, $set->clusterOf(1));

        self::assertSame([1, 2], $this->ids($set->near($this->candidate(3, ['merkel']), self::HOUR)));
    }

    public function testNearFindsSharedTokensAndFingerprintsOnceAndLeavesTheArticleItselfOut(): void
    {
        $set = new StoryCandidateSet();
        $set->add($this->candidate(1, ['merkel', 'afd']));
        $set->add($this->candidate(2, ['other'], fingerprint: 'wire'));
        $set->add($this->candidate(3, ['unrelated']));
        $self = $this->candidate(4, ['merkel', 'afd'], fingerprint: 'wire');
        $set->add($self);

        self::assertSame([1, 2], $this->ids($set->near($self, self::HOUR)));
    }

    public function testNearKeepsArticlesUpToTheWindowApart(): void
    {
        $set = new StoryCandidateSet();
        $set->add($this->candidate(1, ['merkel'], minutes: -60));
        $set->add($this->candidate(2, ['merkel'], minutes: -61));
        $set->add($this->candidate(3, ['merkel'], minutes: 60));

        self::assertSame([1, 3], $this->ids($set->near($this->candidate(4, ['merkel']), self::HOUR)));
    }

    public function testAssignAndMoveChangeTheClusters(): void
    {
        $set = new StoryCandidateSet();
        $set->add($this->candidate(1, ['a'], clusterId: 5));
        $set->add($this->candidate(2, ['a']));
        $set->add($this->candidate(3, ['a'], clusterId: 6));

        self::assertNull($set->clusterOf(2));
        $set->assign([2], 5);
        self::assertSame(5, $set->clusterOf(2));

        $set->moveCluster(5, 6);
        self::assertSame(6, $set->clusterOf(1));
        self::assertSame(6, $set->clusterOf(2));
        self::assertSame(6, $set->clusterOf(3));
    }

    public function testLeadsAreRememberedUntilTheClusterChanges(): void
    {
        $set = new StoryCandidateSet();
        $lead = new StoryLead(new \DateTimeImmutable('2026-12-03 08:00:00'), $this->candidate(1, ['merkel'])->article);
        $other = new StoryLead(new \DateTimeImmutable('2026-12-03 08:00:00'), $this->candidate(2, ['other'])->article);

        self::assertNull($set->lead(5));
        $set->rememberLead(5, $lead);
        $set->rememberLead(6, $other);
        self::assertSame($lead, $set->lead(5));

        $set->assign([1], 5);
        self::assertNull($set->lead(5));
        self::assertSame($other, $set->lead(6));

        $set->rememberLead(5, $lead);
        $set->moveCluster(5, 6);
        self::assertNull($set->lead(5));
        self::assertSame($other, $set->lead(6), 'the target keeps its lead');
    }

    public function testCandidatesKnowHowFarApartTheyAre(): void
    {
        self::assertSame(7200, $this->candidate(1, [], minutes: -60)->secondsApart($this->candidate(2, [], minutes: 60)));
        self::assertSame(7200, $this->candidate(2, [], minutes: 60)->secondsApart($this->candidate(1, [], minutes: -60)));
    }

    /**
     * @param list<string> $tokens
     */
    private function candidate(int $id, array $tokens, ?int $clusterId = null, ?string $fingerprint = null, int $minutes = 0): StoryCandidate
    {
        $seenAt = new \DateTimeImmutable('2026-12-03 09:00:00')->modify(\sprintf('%+d minutes', $minutes));

        return new StoryCandidate(
            new StoryArticle($id, $id, 'title', [], $fingerprint, $seenAt, $clusterId),
            new StoryTokens(array_fill_keys($tokens, true), []),
        );
    }

    /**
     * @param list<StoryCandidate> $candidates
     *
     * @return list<int>
     */
    private function ids(array $candidates): array
    {
        $ids = array_map(static fn (StoryCandidate $candidate): int => $candidate->id(), $candidates);
        sort($ids);

        return $ids;
    }
}
