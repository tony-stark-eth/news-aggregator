<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * What a cluster needs to accept a member: when it started and its first member.
 */
final readonly class StoryLead
{
    public function __construct(
        public \DateTimeImmutable $firstSeenAt,
        public StoryArticle $article,
    ) {
    }
}
