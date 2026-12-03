<?php

declare(strict_types=1);

namespace App\Article\Mercure;

use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;

final readonly class NullMercurePublisherService implements MercurePublisherServiceInterface
{
    public function publishArticleCreated(Article $article): void
    {
        // No-op: Mercure not configured
    }

    public function publishEnrichmentComplete(Article $article): void
    {
        // No-op: Mercure not configured
    }

    public function publishStoryUpdated(StoryCluster $story, array $memberIds, bool $lifted): void
    {
        // No-op: Mercure not configured
    }
}
