<?php

declare(strict_types=1);

namespace App\Article\Cluster;

use App\Article\Entity\StoryCluster;

/**
 * Which stories get an AI coverage comparison (docs/todo/package-15-story-clusters.md, "AI cost"): 3 or more sources,
 * a member within the last 24 hours, no text yet or 2 more sources than when the last one was written, at most 3
 * texts per story, and no request in the last 30 minutes (a failed call is tried again after that).
 * StoryClusterRepository::findCoverageCandidates() asks the same in DQL; needsText() is the part that does not depend
 * on the time, which the handler checks again before it calls the model.
 */
final readonly class CoverageCriteria
{
    public const int MIN_SOURCES = 3;

    public const int NEW_SOURCES_FOR_UPDATE = 2;

    public const int MAX_RUNS = 3;

    public const int ACTIVE_HOURS = 24;

    public const int RETRY_AFTER_MINUTES = 30;

    private function __construct(
        public \DateTimeImmutable $seenSince,
        public \DateTimeImmutable $requestedBefore,
    ) {
    }

    public static function at(\DateTimeImmutable $now): self
    {
        return new self(
            $now->modify(\sprintf('-%d hours', self::ACTIVE_HOURS)),
            $now->modify(\sprintf('-%d minutes', self::RETRY_AFTER_MINUTES)),
        );
    }

    public static function needsText(StoryCluster $story): bool
    {
        if ($story->getSourceCount() < self::MIN_SOURCES || $story->getCoverageRuns() >= self::MAX_RUNS) {
            return false;
        }

        $writtenFor = $story->getCoverageSourceCount();

        return $writtenFor === null || $story->getSourceCount() >= $writtenFor + self::NEW_SOURCES_FOR_UPDATE;
    }
}
