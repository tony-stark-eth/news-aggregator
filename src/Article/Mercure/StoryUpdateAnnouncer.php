<?php

declare(strict_types=1);

namespace App\Article\Mercure;

use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryLift;
use App\Article\Entity\StoryCluster;
use App\Article\Repository\StoryClusterRepositoryInterface;

/**
 * Announces that an article joined a story ("story-updated" with the members and whether the article lifted the
 * story), for a rule join at creation (ArticleCreatedMercureSubscriber) and an embedding join (StoryClusterRefiner).
 */
final readonly class StoryUpdateAnnouncer
{
    public function __construct(
        private MercurePublisherServiceInterface $mercurePublisher,
        private StoryClusterRepositoryInterface $stories,
    ) {
    }

    public function announce(StoryCluster $story, int $articleId): void
    {
        $members = $this->stories->findMembers((int) $story->getId());
        $this->mercurePublisher->publishStoryUpdated(
            $story,
            array_map(static fn (StoryArticle $member): int => $member->id, $members),
            StoryLift::isLiftedBy($articleId, $story->getFirstSeenAt(), $members),
        );
    }
}
