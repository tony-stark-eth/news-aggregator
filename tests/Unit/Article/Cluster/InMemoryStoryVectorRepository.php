<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article\Cluster;

use App\Article\Cluster\RuleBasedStoryClusterer;
use App\Article\Cluster\StoryVector;
use App\Article\Cluster\StoryVectorArticle;
use App\Article\Entity\StoryCluster;
use App\Article\Repository\StoryVectorRepositoryInterface;

/**
 * Vectors next to an InMemoryStoryClusterRepository (articles and memberships), with the candidate filters of the
 * Doctrine query, for StoryClusterRefinerTest.
 */
final class InMemoryStoryVectorRepository implements StoryVectorRepositoryInterface
{
    /**
     * @var array<int, array{string, StoryVector}> article id => model, vector
     */
    private array $vectors = [];

    public function __construct(
        private readonly InMemoryStoryClusterRepository $stories,
    ) {
    }

    /**
     * @param list<float> $values
     */
    public function store(int $articleId, array $values, string $model = 'embed-model'): void
    {
        $this->vectors[$articleId] = [$model, StoryVector::of($values)];
    }

    public function findVectorArticle(int $articleId, string $model): ?StoryVectorArticle
    {
        $article = $this->article($articleId, $model);

        return $article?->vector instanceof StoryVector ? $article : null;
    }

    public function findMemberVectors(int $clusterId, string $model): array
    {
        $members = [];
        foreach ($this->stories->findMemberIds($clusterId) as $id) {
            $members[] = $this->article($id, $model) ?? throw new \LogicException('Unknown article ' . $id);
        }

        return $members;
    }

    public function findVectorCandidates(StoryVectorArticle $article, string $model): iterable
    {
        $oldestStart = $article->seenAt->modify(\sprintf('-%d days', RuleBasedStoryClusterer::MAX_CLUSTER_AGE_DAYS));
        foreach ($this->stories->articles() as $stored) {
            $candidate = $this->article($stored->id, $model);
            $story = $this->stories->findByArticle($stored->id);
            if ($candidate?->vector instanceof StoryVector
                && $candidate->sourceId !== $article->sourceId
                && abs($candidate->seenAt->getTimestamp() - $article->seenAt->getTimestamp()) <= RuleBasedStoryClusterer::WINDOW_SECONDS
                && (! $story instanceof StoryCluster || $story->getFirstSeenAt() >= $oldestStart)) {
                yield $candidate;
            }
        }
    }

    private function article(int $id, string $model): ?StoryVectorArticle
    {
        foreach ($this->stories->articles() as $article) {
            if ($article->id === $id) {
                [$vectorModel, $vector] = $this->vectors[$id] ?? [null, null];

                return new StoryVectorArticle(
                    $id,
                    $article->sourceId,
                    $article->fingerprint,
                    $article->seenAt,
                    $this->stories->members()[$id] ?? null,
                    $vectorModel === $model ? $vector : null,
                );
            }
        }

        return null;
    }
}
