<?php

declare(strict_types=1);

namespace App\Article\Cluster;

use App\Article\Entity\StoryCluster;
use App\Article\Repository\StoryClusterRepositoryInterface;
use Psr\Clock\ClockInterface;

/**
 * Rule-based story clustering (docs/todo/package-15-story-clusters.md): an article joins the cluster of an article
 * that StorySimilarity matches within 48 hours. A cluster takes no members once it is older than seven days, and a
 * new member must match its first member, so a story does not drift into an ongoing topic. When the matches lie in
 * several clusters, the newer clusters are merged into the oldest.
 */
final readonly class RuleBasedStoryClusterer implements StoryClustererInterface
{
    public const int WINDOW_SECONDS = 48 * 3600;

    public const int MAX_CLUSTER_AGE_DAYS = 7;

    public const int CANDIDATE_LIMIT = 3000;

    public function __construct(
        private StoryClusterRepositoryInterface $repository,
        private StoryTokenizer $tokenizer,
        private StorySimilarity $similarity,
        private ClockInterface $clock,
    ) {
    }

    public function recentCandidates(): StoryCandidateSet
    {
        $since = $this->clock->now()->modify(\sprintf('-%d seconds', self::WINDOW_SECONDS));

        return new StoryCandidateSet(fn (): array => array_map(
            $this->candidate(...),
            $this->repository->findStoryArticles($since, self::CANDIDATE_LIMIT),
        ));
    }

    public function cluster(StoryArticle $article, StoryCandidateSet $candidates): ?int
    {
        $candidate = $this->candidate($article);
        if ($article->clusterId !== null) {
            $candidates->add($candidate);

            return $article->clusterId;
        }

        $clusterId = $this->place($candidate, $candidates);
        $candidates->add($candidate);
        if ($clusterId !== null) {
            $candidates->assign([$article->id], $clusterId);
        }

        return $clusterId;
    }

    private function candidate(StoryArticle $article): StoryCandidate
    {
        return new StoryCandidate($article, $this->tokenizer->tokenize($article->title, $article->keywords));
    }

    private function place(StoryCandidate $candidate, StoryCandidateSet $candidates): ?int
    {
        $matches = $this->matches($candidate, $candidates);
        $clusterIds = $this->joinableClusters($candidate, $matches, $candidates);
        if ($clusterIds !== []) {
            return $this->join($candidate, $clusterIds, $candidates);
        }

        foreach ($matches as $match) {
            if ($candidates->clusterOf($match->id()) === null) {
                return $this->form($candidate, $match, $candidates);
            }
        }

        return null;
    }

    /**
     * The matching articles, best first.
     *
     * @return list<StoryCandidate>
     */
    private function matches(StoryCandidate $candidate, StoryCandidateSet $candidates): array
    {
        $scores = [];
        $matches = [];
        foreach ($candidates->near($candidate, self::WINDOW_SECONDS) as $other) {
            $score = $this->similarity->score($candidate, $other);
            if ($score !== null) {
                $scores[$other->id()] = $score;
                $matches[] = $other;
            }
        }

        usort($matches, static fn (StoryCandidate $a, StoryCandidate $b): int => $scores[$b->id()] <=> $scores[$a->id()]);

        return $matches;
    }

    /**
     * @param list<StoryCandidate> $matches
     *
     * @return list<int> the clusters of the matches that take $candidate, oldest (lowest id) first
     */
    private function joinableClusters(StoryCandidate $candidate, array $matches, StoryCandidateSet $candidates): array
    {
        $clusterIds = [];
        foreach ($matches as $match) {
            $clusterId = $candidates->clusterOf($match->id());
            if ($clusterId === null || \in_array($clusterId, $clusterIds, true)) {
                continue;
            }

            $lead = $this->lead($clusterId, $candidates);
            if ($lead instanceof StoryLead && $this->takes($lead, $candidate)) {
                $clusterIds[] = $clusterId;
            }
        }

        sort($clusterIds);

        return $clusterIds;
    }

    private function lead(int $clusterId, StoryCandidateSet $candidates): ?StoryLead
    {
        $lead = $candidates->lead($clusterId) ?? $this->repository->findLead($clusterId);
        if ($lead instanceof StoryLead) {
            $candidates->rememberLead($clusterId, $lead);
        }

        return $lead;
    }

    /**
     * A story takes no members once it is older than MAX_CLUSTER_AGE_DAYS, and a new member must match its first
     * member (whatever the source), so a story does not drift into an ongoing topic. Matching two other members is
     * not enough: in a large story, features about the same person match several members.
     */
    private function takes(StoryLead $lead, StoryCandidate $candidate): bool
    {
        $oldestStart = $candidate->article->seenAt->modify(\sprintf('-%d days', self::MAX_CLUSTER_AGE_DAYS));

        return $lead->firstSeenAt >= $oldestStart && $this->similarity->related($candidate, $this->candidate($lead->article));
    }

    /**
     * @param non-empty-list<int> $clusterIds
     */
    private function join(StoryCandidate $candidate, array $clusterIds, StoryCandidateSet $candidates): ?int
    {
        $intoId = array_shift($clusterIds);
        $into = $this->repository->findById($intoId);
        if (! $into instanceof StoryCluster) {
            return null;
        }

        foreach ($clusterIds as $fromId) {
            $from = $this->repository->findById($fromId);
            if ($from instanceof StoryCluster) {
                $this->repository->merge($from, $into);
                $candidates->moveCluster($fromId, $intoId);
            }
        }

        $into->recordSeen($candidate->article->seenAt);
        $this->repository->attach($into, [$candidate->id()]);

        return $intoId;
    }

    private function form(StoryCandidate $candidate, StoryCandidate $partner, StoryCandidateSet $candidates): int
    {
        $cluster = new StoryCluster($partner->article->seenAt, $candidate->article->seenAt);
        $this->repository->save($cluster);
        $clusterId = (int) $cluster->getId();
        $this->repository->attach($cluster, [$partner->id(), $candidate->id()]);
        $candidates->assign([$partner->id()], $clusterId);

        return $clusterId;
    }
}
