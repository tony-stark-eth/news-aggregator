<?php

declare(strict_types=1);

namespace App\Article\Mercure;

use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;

interface MercurePublisherServiceInterface
{
    public function publishArticleCreated(Article $article): void;

    public function publishEnrichmentComplete(Article $article): void;

    /**
     * An article joined the story: its cards update the "N sources" badge instead of counting a new article.
     *
     * @param list<int> $memberIds the story's articles, so a card without a badge yet can find its story
     * @param bool      $lifted    the article lifted the story (StoryLift): the dashboard counts it once as new
     */
    public function publishStoryUpdated(StoryCluster $story, array $memberIds, bool $lifted): void;
}
