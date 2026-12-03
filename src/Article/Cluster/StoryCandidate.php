<?php

declare(strict_types=1);

namespace App\Article\Cluster;

/**
 * An article with its tokens, as kept in a StoryCandidateSet.
 */
final readonly class StoryCandidate
{
    public function __construct(
        public StoryArticle $article,
        public StoryTokens $tokens,
    ) {
    }

    public function id(): int
    {
        return $this->article->id;
    }

    /**
     * Seconds between the two articles' publication times.
     */
    public function secondsApart(self $other): int
    {
        return abs($this->article->seenAt->getTimestamp() - $other->article->seenAt->getTimestamp());
    }
}
