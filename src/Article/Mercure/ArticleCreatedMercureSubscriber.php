<?php

declare(strict_types=1);

namespace App\Article\Mercure;

use App\Article\Cluster\StoryArticle;
use App\Article\Cluster\StoryLift;
use App\Article\Entity\StoryCluster;
use App\Article\Event\ArticleCreated;
use App\Article\Repository\StoryClusterRepositoryInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * A new article is announced as "created" (the dashboard counts it in the "N new" pill); an article that joined a
 * story updates that story's badge instead, because the story's card is on the page already. When the article lifted
 * the story (a new source within a day, StoryLift), the event says so: the card moved to the top of the newest-first
 * list, so the dashboard counts it once in the pill.
 */
final readonly class ArticleCreatedMercureSubscriber
{
    public function __construct(
        private MercurePublisherServiceInterface $mercurePublisher,
        private StoryClusterRepositoryInterface $stories,
    ) {
    }

    #[AsEventListener(event: ArticleCreated::class)]
    public function onArticleCreated(ArticleCreated $event): void
    {
        $articleId = $event->article->getId();
        $story = $event->joinedStory && $articleId !== null ? $this->stories->findByArticle($articleId) : null;
        if (! $story instanceof StoryCluster) {
            $this->mercurePublisher->publishArticleCreated($event->article);

            return;
        }

        $members = $this->stories->findMembers((int) $story->getId());
        $this->mercurePublisher->publishStoryUpdated(
            $story,
            array_map(static fn (StoryArticle $member): int => $member->id, $members),
            StoryLift::isLiftedBy($articleId, $story->getFirstSeenAt(), $members),
        );
    }
}
