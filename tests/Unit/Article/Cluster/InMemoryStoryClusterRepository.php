<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\CoverageCriteria;
use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryLead;
use App\Article\Cluster\StoryLift;
use App\Article\Entity\StoryCluster;
use App\Article\Repository\StoryClusterRepositoryInterface;

/**
 * Keeps clusters and memberships in arrays, for RuleBasedStoryClustererTest.
 */
final class InMemoryStoryClusterRepository implements StoryClusterRepositoryInterface
{
    /**
     * @var array<int, StoryCluster>
     */
    private array $clusters = [];

    /**
     * @var array<int, int> article id => cluster id
     */
    private array $members = [];

    /**
     * @var list<string>
     */
    private array $calls = [];

    private ?\DateTimeImmutable $since = null;

    private ?int $limit = null;

    private int $nextId = 1;

    /**
     * @var array<int, StoryArticle>
     */
    private array $articles = [];

    /**
     * @param list<StoryArticle> $articles
     */
    public function __construct(array $articles = [])
    {
        foreach ($articles as $article) {
            $this->remember($article);
        }
    }

    /**
     * @return list<string> the writes and lead lookups since the last call
     */
    public function takeCalls(): array
    {
        $calls = $this->calls;
        $this->calls = [];

        return $calls;
    }

    /**
     * @return array<int, int> article id => cluster id
     */
    public function members(): array
    {
        return $this->members;
    }

    /**
     * @return list<StoryArticle> every remembered article, in the order remembered
     */
    public function articles(): array
    {
        return array_values($this->articles);
    }

    public function loadedSince(): ?\DateTimeImmutable
    {
        return $this->since;
    }

    public function loadLimit(): ?int
    {
        return $this->limit;
    }

    public function remember(StoryArticle $article): void
    {
        $this->articles[$article->id] = $article;
        if ($article->clusterId !== null) {
            $this->members[$article->id] = $article->clusterId;
        }
    }

    /**
     * Stores a cluster with the given members, as if an earlier fetch had made it.
     *
     * @param list<StoryArticle> $members
     */
    public function existing(\DateTimeImmutable $firstSeenAt, array $members): int
    {
        $cluster = new StoryCluster($firstSeenAt, $firstSeenAt);
        $this->save($cluster);
        $this->attach($cluster, array_map(static fn (StoryArticle $article): int => $article->id, $members));
        $this->takeCalls();

        return (int) $cluster->getId();
    }

    public function findById(int $id): ?StoryCluster
    {
        return $this->clusters[$id] ?? null;
    }

    public function findByArticle(int $articleId): ?StoryCluster
    {
        return $this->clusters[$this->members[$articleId] ?? 0] ?? null;
    }

    public function findMemberIds(int $clusterId): array
    {
        $ids = array_keys($this->members, $clusterId, true);
        sort($ids);

        return $ids;
    }

    public function findMembers(int $clusterId): array
    {
        return array_map(fn (int $id): StoryArticle => $this->articles[$id], $this->findMemberIds($clusterId));
    }

    public function findStoryArticles(\DateTimeImmutable $since, int $limit): array
    {
        $this->since = $since;
        $this->limit = $limit;

        return array_values($this->articles);
    }

    public function findLead(int $clusterId): ?StoryLead
    {
        $this->calls[] = 'lead ' . $clusterId;
        $memberIds = array_keys($this->members, $clusterId, true);
        $cluster = $this->clusters[$clusterId] ?? null;
        if ($memberIds === [] || ! $cluster instanceof StoryCluster) {
            return null;
        }

        return new StoryLead($cluster->getFirstSeenAt(), $this->articles[min($memberIds)]);
    }

    public function save(StoryCluster $cluster): void
    {
        $this->calls[] = 'save';
        $id = $this->nextId++;
        new \ReflectionProperty(StoryCluster::class, 'id')->setValue($cluster, $id);
        $this->clusters[$id] = $cluster;
    }

    public function attach(StoryCluster $cluster, array $articleIds): void
    {
        $this->calls[] = 'attach ' . implode(',', $articleIds);
        foreach ($articleIds as $articleId) {
            $this->members[$articleId] = (int) $cluster->getId();
        }

        $memberIds = array_keys($this->members, (int) $cluster->getId(), true);
        $sources = array_unique(array_map(fn (int $id): int => $this->articles[$id]->sourceId, $memberIds));
        $cluster->updateCounts(\count($memberIds), \count($sources));
        $this->relift($cluster);
    }

    public function relift(StoryCluster $cluster): void
    {
        $cluster->liftTo(StoryLift::liftedAt($cluster->getFirstSeenAt(), $this->findMembers((int) $cluster->getId())));
    }

    public function merge(StoryCluster $from, StoryCluster $into): void
    {
        $this->calls[] = \sprintf('merge %d into %d', (int) $from->getId(), (int) $into->getId());
        foreach (array_keys($this->members, (int) $from->getId(), true) as $articleId) {
            $this->members[$articleId] = (int) $into->getId();
        }

        unset($this->clusters[(int) $from->getId()]);
    }

    public function detach(StoryCluster $cluster, int $articleId): bool
    {
        $this->calls[] = \sprintf('detach %d from %d', $articleId, (int) $cluster->getId());
        if (($this->members[$articleId] ?? null) === $cluster->getId()) {
            unset($this->members[$articleId]);
        }

        $members = $this->findMembers((int) $cluster->getId());
        if (\count($members) < 2) {
            foreach ($members as $member) {
                unset($this->members[$member->id]);
            }

            unset($this->clusters[(int) $cluster->getId()]);

            return false;
        }

        $seenAt = array_map(static fn (StoryArticle $member): \DateTimeImmutable => $member->seenAt, $members);
        $cluster->respan(min($seenAt), max($seenAt));
        $cluster->updateCounts(\count($members), \count(array_unique(array_map(static fn (StoryArticle $member): int => $member->sourceId, $members))));
        $this->relift($cluster);

        return true;
    }

    public function pruneAfterArticleRemoval(): int
    {
        return 0;
    }

    public function findCoverageCandidates(CoverageCriteria $criteria, int $limit): array
    {
        return [];
    }

    public function markCoverageRequested(array $clusterIds, \DateTimeImmutable $requestedAt): void
    {
    }
}
