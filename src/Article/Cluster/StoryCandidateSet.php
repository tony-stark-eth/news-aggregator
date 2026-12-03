<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * The recent articles one fetch (or one app:cluster-articles run) compares new articles with: tokenised once, with an
 * inverted token index and a fingerprint index. The loader runs on first use, so a fetch without new articles costs
 * no query. Mutable on purpose: stored articles are added, and cluster ids change as stories form and merge.
 */
final class StoryCandidateSet
{
    /**
     * @var array<int, StoryCandidate>
     */
    private array $candidates = [];

    /**
     * @var array<int, int> article id => cluster id
     */
    private array $clusters = [];

    /**
     * @var array<array-key, list<int>> token => article ids
     */
    private array $postings = [];

    /**
     * @var array<string, list<int>> fingerprint => article ids
     */
    private array $fingerprints = [];

    /**
     * @var array<int, StoryLead> cluster id => lead
     */
    private array $leads = [];

    /**
     * @param (\Closure(): iterable<StoryCandidate>)|null $loader
     */
    public function __construct(
        private ?\Closure $loader = null,
    ) {
    }

    public function add(StoryCandidate $candidate): void
    {
        $this->load();
        $id = $candidate->id();
        $this->candidates[$id] = $candidate;
        if ($candidate->article->clusterId !== null) {
            $this->clusters[$id] = $candidate->article->clusterId;
        }

        foreach (array_keys($candidate->tokens->all()) as $token) {
            $this->postings[$token][] = $id;
        }

        if ($candidate->article->fingerprint !== null) {
            $this->fingerprints[$candidate->article->fingerprint][] = $id;
        }
    }

    /**
     * The other articles that share a token or the fingerprint with $candidate and lie at most $windowSeconds apart.
     *
     * @return list<StoryCandidate>
     */
    public function near(StoryCandidate $candidate, int $windowSeconds): array
    {
        $this->load();
        $near = [];
        foreach ($this->idsSharingWith($candidate) as $id) {
            $other = $this->candidates[$id];
            if ($id !== $candidate->id() && $candidate->secondsApart($other) <= $windowSeconds) {
                $near[] = $other;
            }
        }

        return $near;
    }

    public function clusterOf(int $articleId): ?int
    {
        return $this->clusters[$articleId] ?? null;
    }

    /**
     * @param list<int> $articleIds
     */
    public function assign(array $articleIds, int $clusterId): void
    {
        foreach ($articleIds as $articleId) {
            $this->clusters[$articleId] = $clusterId;
        }

        unset($this->leads[$clusterId]);
    }

    public function moveCluster(int $from, int $into): void
    {
        foreach (array_keys($this->clusters, $from, true) as $articleId) {
            $this->clusters[$articleId] = $into;
        }

        unset($this->leads[$from]);
    }

    public function lead(int $clusterId): ?StoryLead
    {
        return $this->leads[$clusterId] ?? null;
    }

    public function rememberLead(int $clusterId, StoryLead $lead): void
    {
        $this->leads[$clusterId] = $lead;
    }

    /**
     * @return list<int>
     */
    private function idsSharingWith(StoryCandidate $candidate): array
    {
        $lists = [];
        foreach (array_keys($candidate->tokens->all()) as $token) {
            $lists[] = $this->postings[$token] ?? [];
        }

        $lists[] = $this->fingerprints[$candidate->article->fingerprint ?? ''] ?? [];

        return array_values(array_unique(array_merge(...$lists)));
    }

    private function load(): void
    {
        if (! $this->loader instanceof \Closure) {
            return;
        }

        $loader = $this->loader;
        $this->loader = null;
        foreach ($loader() as $candidate) {
            $this->add($candidate);
        }
    }
}
